<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Hryvinskyi\Llm\Model\Usage\UsageDayReaderInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayRetentionInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayStoreInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The daily usage: one row per UTC day and feature, added to by every call that got as far as a provider.
 *
 * A call is added in one statement, `INSERT … ON DUPLICATE KEY UPDATE x = x + VALUES(x)`: the row is created or
 * added to atomically, with no read before the write, so two processes counting the same day and feature never
 * lose a call. The primary key (day, feature) serves every read, which sums a range of days.
 *
 * @phpstan-import-type UsageTotals from UsageDayReaderInterface
 */
class UsageDay extends AbstractDb implements
    UsageDayStoreInterface,
    UsageDayReaderInterface,
    UsageDayRetentionInterface
{
    public const TABLE = 'hryvinskyi_llm_usage_day';
    public const DAY = 'day';
    public const FEATURE_KEY = 'feature_key';
    public const CALLS = 'calls';
    public const FAILED = 'failed';
    public const INPUT_TOKENS = 'input_tokens';
    public const OUTPUT_TOKENS = 'output_tokens';
    public const COST_NANO = 'cost_nano';
    public const UNPRICED = 'unpriced';
    public const ESTIMATED = 'estimated';

    /**
     * The columns a call adds to, in the order of the insert
     */
    private const COUNTS = [
        self::CALLS,
        self::FAILED,
        self::INPUT_TOKENS,
        self::OUTPUT_TOKENS,
        self::COST_NANO,
        self::UNPRICED,
        self::ESTIMATED,
    ];

    /**
     * The day and the feature are the key; the table has no generated id
     *
     * @var bool
     */
    protected $_isPkAutoIncrement = false;

    /**
     * Bind the resource to its table
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE, self::DAY);
    }

    /**
     * @inheritDoc
     */
    public function add(
        string $day,
        string $featureKey,
        bool $failed,
        int $inputTokens,
        int $outputTokens,
        ?int $costNano,
        bool $costEstimated
    ): void {
        $connection = $this->writableConnection();
        $columns = [$connection->quoteIdentifier(self::DAY), $connection->quoteIdentifier(self::FEATURE_KEY)];
        $updates = [];
        foreach (self::COUNTS as $count) {
            $column = $connection->quoteIdentifier($count);
            $columns[] = $column;
            $updates[] = sprintf('%1$s = %1$s + VALUES(%1$s)', $column);
        }
        $connection->query(
            sprintf(
                'INSERT INTO %s (%s) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE %s',
                $connection->quoteIdentifier($this->getMainTable()),
                implode(', ', $columns),
                implode(', ', $updates)
            ),
            [
                $day,
                $featureKey,
                1,
                (int) $failed,
                max(0, $inputTokens),
                max(0, $outputTokens),
                max(0, $costNano ?? 0),
                (int) ($costNano === null),
                (int) ($costNano !== null && $costEstimated),
            ]
        );
    }

    /**
     * @inheritDoc
     */
    public function totals(string $fromDay, string $toDay, string $featureKey = ''): array
    {
        $connection = $this->writableConnection();
        $select = $this->summed($connection, $fromDay, $toDay);
        if ($featureKey !== '') {
            $select->where(self::FEATURE_KEY . ' = ?', $featureKey);
        }
        $row = $connection->fetchRow($select);

        return $this->totalsOf(is_array($row) ? $row : []);
    }

    /**
     * @inheritDoc
     */
    public function byFeature(string $fromDay, string $toDay): array
    {
        return $this->grouped(self::FEATURE_KEY, $fromDay, $toDay);
    }

    /**
     * @inheritDoc
     */
    public function byDay(string $fromDay, string $toDay): array
    {
        return $this->grouped(self::DAY, $fromDay, $toDay);
    }

    /**
     * @inheritDoc
     */
    public function deleteDaysBefore(string $day, int $limit): int
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'DELETE FROM %1$s WHERE %2$s < ? ORDER BY %2$s LIMIT %3$d',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::DAY),
                max(1, $limit)
            ),
            [$day]
        );

        return $statement->rowCount();
    }

    /**
     * The range's sums grouped by a column, by that column's value
     *
     * @param string $column
     * @param string $fromDay
     * @param string $toDay
     * @return array<string, UsageTotals>
     * @throws LocalizedException
     */
    private function grouped(string $column, string $fromDay, string $toDay): array
    {
        $connection = $this->writableConnection();
        $select = $this->summed($connection, $fromDay, $toDay)
            ->columns(['grouped_by' => $column])
            ->group($column);
        $grouped = [];
        foreach ($connection->fetchAll($select) as $row) {
            if (!is_array($row) || !is_scalar($row['grouped_by'] ?? null)) {
                continue;
            }
            $grouped[(string) $row['grouped_by']] = $this->totalsOf($row);
        }

        return $grouped;
    }

    /**
     * The sums of every count over a range of days
     *
     * @param AdapterInterface $connection
     * @param string $fromDay
     * @param string $toDay
     * @return Select
     */
    private function summed(AdapterInterface $connection, string $fromDay, string $toDay): Select
    {
        $sums = [];
        foreach (self::COUNTS as $count) {
            $sums[$count] = sprintf('COALESCE(SUM(%s), 0)', $connection->quoteIdentifier($count));
        }

        return $connection->select()
            ->from($this->getMainTable(), $sums)
            ->where(self::DAY . ' >= ?', $fromDay)
            ->where(self::DAY . ' <= ?', $toDay);
    }

    /**
     * The counts of a row the database returned; 0 for any that is missing
     *
     * @param array<mixed> $row
     * @return UsageTotals
     */
    private function totalsOf(array $row): array
    {
        return [
            'calls' => $this->counted($row[self::CALLS] ?? null),
            'failed' => $this->counted($row[self::FAILED] ?? null),
            'input_tokens' => $this->counted($row[self::INPUT_TOKENS] ?? null),
            'output_tokens' => $this->counted($row[self::OUTPUT_TOKENS] ?? null),
            'cost_nano' => $this->counted($row[self::COST_NANO] ?? null),
            'unpriced' => $this->counted($row[self::UNPRICED] ?? null),
            'estimated' => $this->counted($row[self::ESTIMATED] ?? null),
        ];
    }

    /**
     * A count the database returned; 0 when there is none
     *
     * @param mixed $value
     * @return int
     */
    private function counted(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The resource's connection
     *
     * @return AdapterInterface
     * @throws LocalizedException when there is none
     */
    private function writableConnection(): AdapterInterface
    {
        $connection = $this->getConnection();
        if (!$connection instanceof AdapterInterface) {
            throw new LocalizedException(__('The table of the AI daily usage cannot be reached.'));
        }

        return $connection;
    }
}
