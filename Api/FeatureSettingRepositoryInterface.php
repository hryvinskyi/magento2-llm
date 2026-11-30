<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Magento\Framework\Exception\CouldNotSaveException;

/**
 * The merchant's settings of the registered features, one per feature key.
 *
 * A feature without a stored setting is off and overrides nothing. A setting stored for a feature no module
 * registers any more is ignored, never deleted: re-enabling the module brings its settings back.
 *
 * @api
 */
interface FeatureSettingRepositoryInterface
{
    /**
     * The setting of one registered feature: the stored one, or off with nothing overridden
     *
     * @param string $featureKey
     * @return FeatureSettingInterface
     * @throws UnknownFeatureException when no feature is registered under the key
     */
    public function get(string $featureKey): FeatureSettingInterface;

    /**
     * The setting of every registered feature, by feature key
     *
     * @return array<string, FeatureSettingInterface>
     */
    public function all(): array;

    /**
     * Store a setting, replacing the feature's previous one
     *
     * @param FeatureSettingInterface $setting
     * @return void
     * @throws InvalidFeatureSettingException when the setting is refused; its reason says why
     * @throws CouldNotSaveException when the setting cannot be written
     */
    public function save(FeatureSettingInterface $setting): void;
}
