<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Hryvinskyi\Llm\Model\Budget\BudgetRetentionInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetStoreInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Counts attempts of each feature's daily limit, one row per feature key and UTC day.
 *
 * Each method is one statement on the resource's connection, run as it is called. The limit is kept by
 * takeOne(): `UPDATE … SET attempts = attempts + 1 WHERE feature_key = ? AND day = ? AND attempts < ?`. The
 * database evaluates that condition on the row it locks for the update, never on a value read earlier, so of two
 * processes asking for the last attempt exactly one changes the row and the other changes nothing.
 *
 * The platform's adapter runs a statement again after a lost connection when no transaction is open, so a count
 * that reached the database before the connection dropped can be counted a second time. Attempts are therefore
 * counted twice at worst, never lost.
 */
class Budget extends AbstractDb implements BudgetStoreInterface, BudgetRetentionInterface
{
    public const TABLE = 'hryvinskyi_llm_budget';
    public const FEATURE_KEY = 'feature_key';
    public const DAY = 'day';
    public const ATTEMPTS = 'attempts';

    /**
     * The feature key and the day are the key; the table has no generated id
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
        $this->_init(self::TABLE, self::FEATURE_KEY);
    }

    /**
     * @inheritDoc
     */
    public function openDay(string $featureKey, string $day): void
    {
        $this->writableConnection()->insertOnDuplicate(
            $this->getMainTable(),
            [self::FEATURE_KEY => $featureKey, self::DAY => $day, self::ATTEMPTS => 0],
            [self::FEATURE_KEY]
        );
    }

    /**
     * @inheritDoc
     */
    public function takeOne(string $featureKey, string $day, int $dailyLimit): bool
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'UPDATE %1$s SET %2$s = %2$s + 1 WHERE %3$s = ? AND %4$s = ? AND %2$s < ?',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::ATTEMPTS),
                $connection->quoteIdentifier(self::FEATURE_KEY),
                $connection->quoteIdentifier(self::DAY)
            ),
            [$featureKey, $day, $dailyLimit]
        );

        return $statement->rowCount() === 1;
    }

    /**
     * @inheritDoc
     */
    public function count(string $featureKey, string $day, int $attempts): void
    {
        $connection = $this->writableConnection();
        $connection->query(
            sprintf(
                'UPDATE %1$s SET %2$s = %2$s + ? WHERE %3$s = ? AND %4$s = ?',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::ATTEMPTS),
                $connection->quoteIdentifier(self::FEATURE_KEY),
                $connection->quoteIdentifier(self::DAY)
            ),
            [$attempts, $featureKey, $day]
        );
    }

    /**
     * @inheritDoc
     */
    public function attempts(string $featureKey, string $day): int
    {
        $connection = $this->writableConnection();
        $attempts = $connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), [self::ATTEMPTS])
                ->where(self::FEATURE_KEY . ' = ?', $featureKey)
                ->where(self::DAY . ' = ?', $day)
        );

        return is_numeric($attempts) ? (int) $attempts : 0;
    }

    /**
     * @inheritDoc
     */
    public function deleteDaysBefore(string $day, int $limit): int
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'DELETE FROM %s WHERE %s < ? LIMIT %d',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::DAY),
                max(1, $limit)
            ),
            [$day]
        );

        return $statement->rowCount();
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
            throw new LocalizedException(__('The table of the AI daily limits cannot be reached.'));
        }

        return $connection;
    }
}
