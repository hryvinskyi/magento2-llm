<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Hryvinskyi\Llm\Model\Health\ProviderHealthStoreInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The providers that refused their stored key: one row per refused provider, keyed by its code.
 *
 * A refusal is kept by `INSERT IGNORE`: a provider that is kept as refused already keeps the moment of its first
 * refusal, in one statement and without a read before the write, so two processes that see a refusal at once
 * never move it. The moments are written and read in UTC: the platform's connection runs in UTC, so
 * `UNIX_TIMESTAMP()` of a stored moment is the moment that was written.
 */
class ProviderHealth extends AbstractDb implements ProviderHealthStoreInterface
{
    public const TABLE = 'hryvinskyi_llm_provider_health';
    public const PROVIDER_CODE = 'provider_code';
    public const REFUSED_SINCE = 'refused_since';

    /**
     * The provider code is the key; the table has no generated id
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
        $this->_init(self::TABLE, self::PROVIDER_CODE);
    }

    /**
     * @inheritDoc
     */
    public function refusedSince(string $providerCode): ?int
    {
        $connection = $this->writableConnection();
        $since = $connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), ['since' => $this->secondsOf($connection)])
                ->where(self::PROVIDER_CODE . ' = ?', $providerCode)
        );

        return is_numeric($since) ? (int) $since : null;
    }

    /**
     * @inheritDoc
     */
    public function refused(): array
    {
        $connection = $this->writableConnection();
        $refused = [];
        $pairs = $connection->fetchPairs(
            $connection->select()->from(
                $this->getMainTable(),
                [self::PROVIDER_CODE, 'since' => $this->secondsOf($connection)]
            )
        );
        foreach ($pairs as $code => $since) {
            if (is_numeric($since)) {
                $refused[(string) $code] = (int) $since;
            }
        }

        return $refused;
    }

    /**
     * @inheritDoc
     */
    public function markRefused(string $providerCode, string $at): void
    {
        $connection = $this->writableConnection();
        $connection->query(
            sprintf(
                'INSERT IGNORE INTO %s (%s, %s) VALUES (?, ?)',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::PROVIDER_CODE),
                $connection->quoteIdentifier(self::REFUSED_SINCE)
            ),
            [$providerCode, $at]
        );
    }

    /**
     * @inheritDoc
     */
    public function clear(string $providerCode): void
    {
        $connection = $this->writableConnection();
        $connection->delete($this->getMainTable(), [self::PROVIDER_CODE . ' = ?' => $providerCode]);
    }

    /**
     * The stored moment as seconds since the Unix epoch, as a column of a select
     *
     * A column with parentheses is read by the select as an expression, not as a column name.
     *
     * @param AdapterInterface $connection
     * @return string
     */
    private function secondsOf(AdapterInterface $connection): string
    {
        return sprintf('UNIX_TIMESTAMP(%s)', $connection->quoteIdentifier(self::REFUSED_SINCE));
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
            throw new LocalizedException(__('The table of the AI providers\' health cannot be reached.'));
        }

        return $connection;
    }
}
