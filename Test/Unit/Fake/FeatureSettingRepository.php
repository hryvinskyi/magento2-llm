<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;

/**
 * Feature settings held in memory, checked by the real rules when saved
 */
class FeatureSettingRepository implements FeatureSettingRepositoryInterface
{
    /**
     * @var array<string, FeatureSettingInterface>
     */
    private array $stored = [];

    /**
     * @param FeatureRegistryInterface $features
     * @param FeatureSettingRules $rules
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly FeatureSettingRules $rules
    ) {
    }

    /**
     * Store a setting without checking it, as a hand-written row would be
     *
     * @param FeatureSettingInterface $setting
     * @return void
     */
    public function plant(FeatureSettingInterface $setting): void
    {
        $this->stored[$setting->getFeatureKey()] = $setting;
    }

    public function get(string $featureKey): FeatureSettingInterface
    {
        if (!$this->features->has($featureKey)) {
            throw new UnknownFeatureException($featureKey);
        }

        return $this->stored[$featureKey] ?? new FeatureSetting($featureKey, false);
    }

    public function all(): array
    {
        $all = [];
        foreach (array_keys($this->features->all()) as $key) {
            $all[$key] = $this->get($key);
        }

        return $all;
    }

    public function save(FeatureSettingInterface $setting): void
    {
        $this->rules->assertSavable($setting);
        $this->stored[$setting->getFeatureKey()] = $setting;
    }
}
