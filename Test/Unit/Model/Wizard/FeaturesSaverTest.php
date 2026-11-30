<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Wizard\FeaturesRequestReader;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSaver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The wizard sets each feature's switch, tier and daily limit and keeps what it does not set: a pinned provider and
 * model, and the stored daily limit when none is sent. A key no feature is registered under, or a limit out of range,
 * refuses the request before anything is written; the same request saved twice leaves the same settings
 *
 * @phpstan-import-type FeatureRequest from FeaturesRequestReader
 */
class FeaturesSaverTest extends TestCase
{
    use AssertsWizardRefusal;
    use BuildsTheFeatures;

    protected function setUp(): void
    {
        $this->storeNoFeatureSettings();
    }

    public function testTheSwitchTierAndLimitAreStoredAndAPinnedProviderIsKept(): void
    {
        $this->featureSettings->plant(new FeatureSetting('test_suggest', false, 'test_other', 'other-model', 40));

        $this->featuresSaver()->save([
            ['key' => 'test_suggest', 'enabled' => true, 'tier' => ModelTier::Stronger, 'dailyLimit' => 75],
        ]);

        $stored = $this->featureSettings->get('test_suggest');
        self::assertTrue($stored->isEnabled());
        self::assertSame(ModelTier::Stronger, $stored->getTier());
        self::assertSame(75, $stored->getDailyLimit());
        self::assertSame('test_other', $stored->getProviderCode());
        self::assertSame('other-model', $stored->getModel());
    }

    public function testNoLimitSentKeepsTheStoredOneAndTheDeclaredDefaultStaysTheDefault(): void
    {
        $this->featureSettings->plant(new FeatureSetting('test_suggest', true, null, null, 40));

        $this->featuresSaver()->save([
            ['key' => 'test_suggest', 'enabled' => false, 'tier' => ModelTier::Default, 'dailyLimit' => null],
            ['key' => 'test_digest', 'enabled' => true, 'tier' => ModelTier::Default, 'dailyLimit' => null],
        ]);

        self::assertSame(40, $this->featureSettings->get('test_suggest')->getDailyLimit());
        self::assertFalse($this->featureSettings->get('test_suggest')->isEnabled());
        self::assertNull($this->featureSettings->get('test_digest')->getDailyLimit());
        self::assertTrue($this->featureSettings->get('test_digest')->isEnabled());
    }

    public function testTheSameRequestSavedTwiceLeavesTheSameSettings(): void
    {
        $request = [['key' => 'test_suggest', 'enabled' => true, 'tier' => ModelTier::Stronger, 'dailyLimit' => 9]];
        $saver = $this->featuresSaver();

        $saver->save($request);
        $once = $this->featureSettings->all();
        $saver->save($request);

        self::assertEquals($once, $this->featureSettings->all());
    }

    /**
     * @param FeatureRequest $refused
     */
    #[DataProvider('refusedFeatures')]
    public function testARefusedFeatureRefusesTheRequestBeforeAnythingIsWritten(string $reason, array $refused): void
    {
        $first = ['key' => 'test_digest', 'enabled' => true, 'tier' => ModelTier::Default, 'dailyLimit' => 3];

        self::assertWizardRefused($reason, fn () => $this->featuresSaver()->save([$first, $refused]));
        self::assertFalse($this->featureSettings->get('test_digest')->isEnabled());
    }

    /**
     * @return array<string, array{string, FeatureRequest}>
     */
    public static function refusedFeatures(): array
    {
        $feature = static fn (string $key, ?int $limit): array => [
            'key' => $key,
            'enabled' => true,
            'tier' => ModelTier::Default,
            'dailyLimit' => $limit,
        ];

        return [
            'a key no feature is registered under' => [
                FeaturesSaver::REASON_UNKNOWN_FEATURE,
                $feature('gone_feature', null),
            ],
            'no limit, which the wizard never sets' => [FeaturesSaver::REASON_DAILY_LIMIT, $feature('test_suggest', 0)],
            'a negative limit' => [FeaturesSaver::REASON_DAILY_LIMIT, $feature('test_suggest', -1)],
            'a limit above the highest' => [FeaturesSaver::REASON_DAILY_LIMIT, $feature('test_suggest', 1000001)],
        ];
    }

    public function testASettingTheFeatureRulesRefuseIsRefusedWithTheirReason(): void
    {
        $this->featureSettings->plant(new FeatureSetting('test_suggest', true, 'gone_provider', 'gone-model'));

        self::assertWizardRefused('provider', fn () => $this->featuresSaver()->save([
            ['key' => 'test_suggest', 'enabled' => true, 'tier' => ModelTier::Default, 'dailyLimit' => null],
        ]));
    }
}
