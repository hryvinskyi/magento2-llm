<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Stores the merchant's feature settings, one row per feature key.
 *
 * The feature key a module registers is the primary key, never a generated id: writing a key's setting inserts
 * its row the first time and replaces it afterwards. Rows are read and written as plain arrays; the repository
 * turns them into values.
 */
class FeatureSetting extends AbstractDb
{
    public const TABLE = 'hryvinskyi_llm_feature';
    public const FEATURE_KEY = 'feature_key';
    public const IS_ENABLED = 'is_enabled';
    public const PROVIDER_CODE = 'provider_code';
    public const MODEL = 'model';
    public const DAILY_LIMIT = 'daily_limit';
    public const TIER = 'tier';

    /**
     * The feature key is the key; the table has no generated id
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
     * Every stored row
     *
     * @return list<array<mixed>>
     * @throws LocalizedException when the database cannot be reached
     */
    public function readAll(): array
    {
        $connection = $this->writableConnection();
        $rows = $connection->fetchAll($connection->select()->from($this->getMainTable()));

        return array_values(array_filter($rows, 'is_array'));
    }

    /**
     * The row stored under a feature key; null when there is none
     *
     * @param string $featureKey
     * @return array<mixed>|null
     * @throws LocalizedException when the database cannot be reached
     */
    public function readOne(string $featureKey): ?array
    {
        $connection = $this->writableConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->getMainTable())
                ->where(self::FEATURE_KEY . ' = ?', $featureKey)
        );

        return is_array($row) ? $row : null;
    }

    /**
     * Insert a feature key's row, or replace the one stored
     *
     * @param string $featureKey
     * @param bool $enabled
     * @param string|null $providerCode
     * @param string|null $model
     * @param int|null $dailyLimit
     * @param string $tier the tier's value
     * @return void
     * @throws LocalizedException when the database cannot be reached
     */
    public function write(
        string $featureKey,
        bool $enabled,
        ?string $providerCode,
        ?string $model,
        ?int $dailyLimit,
        string $tier
    ): void {
        $this->writableConnection()->insertOnDuplicate(
            $this->getMainTable(),
            [
                self::FEATURE_KEY => $featureKey,
                self::IS_ENABLED => (int) $enabled,
                self::PROVIDER_CODE => $providerCode,
                self::MODEL => $model,
                self::DAILY_LIMIT => $dailyLimit,
                self::TIER => $tier,
            ],
            [self::IS_ENABLED, self::PROVIDER_CODE, self::MODEL, self::DAILY_LIMIT, self::TIER]
        );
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
            throw new LocalizedException(__('The feature settings table cannot be reached.'));
        }

        return $connection;
    }
}
