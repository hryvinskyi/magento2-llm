<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Model\ResourceModel\FeatureSetting as FeatureSettingResource;
use Magento\Framework\Exception\CouldNotSaveException;

/**
 * The feature settings stored in their own table, keyed by the feature key a module registers.
 *
 * Nothing is kept between reads: a setting is read when it is asked for. A row whose feature no module registers
 * any more stays in the table and is left out of all(). A stored value that cannot be read as its column's type
 * (written by hand) reads as not set; a stored tier that is not one reads as `default`.
 */
class FeatureSettingRepository implements FeatureSettingRepositoryInterface
{
    /**
     * @param FeatureSettingResource $resource
     * @param FeatureRegistryInterface $features
     * @param FeatureSettingFactoryInterface $settingFactory
     * @param FeatureSettingRules $rules
     */
    public function __construct(
        private readonly FeatureSettingResource $resource,
        private readonly FeatureRegistryInterface $features,
        private readonly FeatureSettingFactoryInterface $settingFactory,
        private readonly FeatureSettingRules $rules
    ) {
    }

    /**
     * @inheritDoc
     */
    public function get(string $featureKey): FeatureSettingInterface
    {
        if (!$this->features->has($featureKey)) {
            throw new UnknownFeatureException($featureKey);
        }
        $row = $this->resource->readOne($featureKey);

        return $row === null ? $this->settingFactory->create($featureKey, false) : $this->fromRow($featureKey, $row);
    }

    /**
     * @inheritDoc
     */
    public function all(): array
    {
        $rows = [];
        foreach ($this->resource->readAll() as $row) {
            $key = $row[FeatureSettingResource::FEATURE_KEY] ?? null;
            if (is_string($key)) {
                $rows[$key] = $row;
            }
        }
        $settings = [];
        foreach (array_keys($this->features->all()) as $key) {
            $settings[$key] = isset($rows[$key])
                ? $this->fromRow($key, $rows[$key])
                : $this->settingFactory->create($key, false);
        }

        return $settings;
    }

    /**
     * @inheritDoc
     */
    public function save(FeatureSettingInterface $setting): void
    {
        $this->rules->assertSavable($setting);
        try {
            $this->resource->write(
                $setting->getFeatureKey(),
                $setting->isEnabled(),
                $setting->getProviderCode(),
                $setting->getModel(),
                $setting->getDailyLimit(),
                $setting->getTier()->value
            );
        } catch (\Exception $exception) {
            throw new CouldNotSaveException(
                __('The settings of AI feature "%1" could not be saved.', $setting->getFeatureKey()),
                $exception
            );
        }
    }

    /**
     * A stored row as a setting
     *
     * @param string $featureKey
     * @param array<mixed> $row
     * @return FeatureSettingInterface
     */
    private function fromRow(string $featureKey, array $row): FeatureSettingInterface
    {
        $limit = $row[FeatureSettingResource::DAILY_LIMIT] ?? null;

        return $this->settingFactory->create(
            $featureKey,
            (bool) ($row[FeatureSettingResource::IS_ENABLED] ?? false),
            $this->text($row[FeatureSettingResource::PROVIDER_CODE] ?? null),
            $this->text($row[FeatureSettingResource::MODEL] ?? null),
            is_numeric($limit) ? (int) $limit : null,
            $this->tier($row[FeatureSettingResource::TIER] ?? null)
        );
    }

    /**
     * A stored tier; a missing or unknown value reads as the default tier
     *
     * @param mixed $value
     * @return ModelTier
     */
    private function tier(mixed $value): ModelTier
    {
        return (is_string($value) ? ModelTier::tryFrom($value) : null) ?? ModelTier::Default;
    }

    /**
     * A nullable text column; empty reads as not set
     *
     * @param mixed $value
     * @return string|null
     */
    private function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
