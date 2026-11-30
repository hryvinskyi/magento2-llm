<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Settings;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Settings\ConfigProviderSettings;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Hryvinskyi\Llm\Test\Unit\Fake\ScopeConfig;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

/**
 * A tier's model is read from the provider field the tier maps to, and a tier mapped to none names no model
 */
class ConfigProviderSettingsTest extends TestCase
{
    public function testTheStrongerTierReadsTheStrongerModelPath(): void
    {
        $settings = $this->settings([
            'hryvinskyi_llm/provider_acme/model' => 'acme-small',
            'hryvinskyi_llm/provider_acme/strong_model' => ' acme-large ',
        ]);

        self::assertSame('acme-large', $settings->tierModel('acme', ModelTier::Stronger));
        self::assertSame('', $settings->tierModel('acme', ModelTier::Default));
        self::assertSame('acme-small', $settings->model('acme'));
    }

    public function testAStrongerTierWithoutAStoredModelNamesNone(): void
    {
        self::assertSame('', $this->settings([])->tierModel('acme', ModelTier::Stronger));
    }

    public function testTheStrongerModelPathIsPublishedBesideTheOthers(): void
    {
        self::assertSame(
            'hryvinskyi_llm/provider_acme/strong_model',
            (new ProviderPaths())->path('acme', ProviderPaths::STRONG_MODEL)
        );
        self::assertSame(
            'hryvinskyi_llm/provider_acme/manual_prices',
            (new ProviderPaths())->path('acme', ProviderPaths::MANUAL_PRICES)
        );
        self::assertSame('acme', (new ProviderPaths())->providerCodeOf('hryvinskyi_llm/provider_acme/manual_prices'));
    }

    /**
     * Provider settings over the given stored values
     *
     * @param array<string, mixed> $values
     * @return ConfigProviderSettings
     */
    private function settings(array $values): ConfigProviderSettings
    {
        return new ConfigProviderSettings(new ScopeConfig($values), new ProviderPaths(), new Json());
    }
}
