<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Protocol\FeatureSettingsInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\FeatureStanding;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;

/**
 * Hands out the settings the test sets, or throws what the test says, and counts how often it was asked.
 *
 * As a standing, settings that are off or without a connection are stopped by the stop the test sets, else
 * `feature_off` when they are off and `not_configured` when they are on. A stop set beside settings that are on
 * with a connection is refused, as a real standing refuses it.
 */
class FeatureSettings implements FeatureSettingsInterface, FeatureStandingsInterface
{
    /**
     * @var FeatureState|null what stops settings that are off or without a connection; derived when null
     */
    public ?FeatureState $stop = null;

    /**
     * @var string
     */
    public string $providerCode = 'test_provider';

    /**
     * @var int
     */
    public int $reads = 0;

    /**
     * @param ResolvedSettingsInterface $settings
     * @param \Throwable|null $failure what forFeature() throws instead; nothing when null
     */
    public function __construct(
        public ResolvedSettingsInterface $settings,
        public ?\Throwable $failure = null
    ) {
    }

    public function forFeature(string $featureKey): ResolvedSettingsInterface
    {
        $this->reads++;
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->settings;
    }

    public function standing(string $featureKey): FeatureStanding
    {
        $settings = $this->forFeature($featureKey);
        if ($settings->isEnabled() && $settings->getConnection() !== null && $this->stop === null) {
            return new FeatureStanding($settings, $this->providerCode);
        }
        $derived = $settings->isEnabled() ? FeatureState::NotConfigured : FeatureState::FeatureOff;

        return new FeatureStanding($settings, $this->providerCode, $this->stop ?? $derived);
    }
}
