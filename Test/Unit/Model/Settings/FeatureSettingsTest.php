<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Settings;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Connection\ConnectionResolver;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Model\Settings\CallLimits;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;
use Hryvinskyi\Llm\Model\Settings\DecisionThresholds;
use Hryvinskyi\Llm\Model\Settings\FeatureSettings;
use Hryvinskyi\Llm\Model\Settings\ThresholdRules;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingRepository;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureStandingFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderStatusFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ResolvedSettingsFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * How one feature is served: off, unserved, or with a connection, and with which thresholds and limit
 */
class FeatureSettingsTest extends TestCase
{
    use DeclaresTestProviders;

    private const KEY = 'sk-test-credential-71c2';

    /**
     * @var ModuleSettings
     */
    private ModuleSettings $module;
    /**
     * @var ProviderSettings
     */
    private ProviderSettings $providerSettings;
    /**
     * @var FeatureSettingRepository
     */
    private FeatureSettingRepository $stored;
    /**
     * @var ProviderHealthStore
     */
    private ProviderHealthStore $health;

    protected function setUp(): void
    {
        $this->health = new ProviderHealthStore();
        $this->module = new ModuleSettings(true, ['decision' => 'test_decider', 'writing' => 'test_writer']);
        $this->providerSettings = new ProviderSettings();
        foreach (['test_decider', 'test_writer', 'test_both'] as $code) {
            $this->providerSettings->set($code, self::KEY);
        }
        $this->stored = new FeatureSettingRepository(
            self::testFeatures(),
            new FeatureSettingRules(self::testFeatures(), new ProviderEligibility(self::testProviders()))
        );
    }

    public function testAnUnregisteredKeyIsAProgrammingError(): void
    {
        $this->expectException(UnknownFeatureException::class);

        $this->settings()->forFeature('nobody_registers_this');
    }

    public function testAFeatureNobodySwitchedOnIsOff(): void
    {
        $settings = $this->settings()->forFeature('test_write');

        self::assertFalse($settings->isEnabled());
        self::assertNull($settings->getConnection());
        self::assertSame(FeatureState::FeatureOff, $this->settings()->standing('test_write')->getStop());
    }

    public function testAFeatureIsOffWhileTheModuleIsOff(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->module->enabled = false;

        $settings = $this->settings()->forFeature('test_write');

        self::assertFalse($settings->isEnabled());
        self::assertNull($settings->getConnection());
        self::assertSame(FeatureState::ModuleOff, $this->settings()->standing('test_write')->getStop());
    }

    public function testTheModuleSwitchComesBeforeTheFeatureSwitch(): void
    {
        $this->module->enabled = false;

        $standing = $this->settings()->standing('test_write');

        self::assertSame(FeatureState::ModuleOff, $standing->getStop());
        self::assertSame('', $standing->getProviderCode());
    }

    public function testAServedFeatureStandsWithoutAStopAndNamesItsProviderInside(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));

        $standing = $this->settings()->standing('test_write');

        self::assertNull($standing->getStop());
        self::assertSame('test_writer', $standing->getProviderCode());
        self::assertSame('test_writer', $standing->getSettings()->getConnection()?->getProvider()->getCode());
    }

    public function testASwitchedOnFeatureIsServedByItsAbilitysDefaultProvider(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));

        $settings = $this->settings()->forFeature('test_write');
        $connection = $settings->getConnection();

        self::assertTrue($settings->isEnabled());
        self::assertNotNull($connection);
        self::assertSame('test_writer', $connection->getProvider()->getCode());
        self::assertSame('writer-model', $connection->getModel());
        self::assertSame('https://writer.test.example', $connection->getEndpoint());
        self::assertSame(self::KEY, $connection->getCredential());
    }

    public function testTheFeaturesProviderAndModelComeBeforeTheDefaults(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true, 'test_both', 'chosen-model'));

        $connection = $this->settings()->forFeature('test_write')->getConnection();

        self::assertNotNull($connection);
        self::assertSame('test_both', $connection->getProvider()->getCode());
        self::assertSame('chosen-model', $connection->getModel());
    }

    public function testTheFeaturesProviderWithoutAModelUsesTheProvidersModel(): void
    {
        $this->providerSettings->set('test_both', self::KEY, '', 'set-model');
        $this->stored->save(new FeatureSetting('test_write', true, 'test_both'));

        self::assertSame('set-model', $this->settings()->forFeature('test_write')->getConnection()?->getModel());
    }

    public function testAStoredModelWithoutAProviderIsNotAppliedToTheDefaultProvider(): void
    {
        $this->stored->plant(new FeatureSetting('test_write', true, null, 'stale-model'));

        self::assertSame('writer-model', $this->settings()->forFeature('test_write')->getConnection()?->getModel());
    }

    public function testTheDefaultTierAsksForTheProvidersModelSetting(): void
    {
        $this->providerSettings->set('test_writer', self::KEY, '', 'set-model');
        $this->providerSettings->setStrongModel('test_writer', 'strong-model');
        $this->stored->save(new FeatureSetting('test_write', true, null, null, null, ModelTier::Default));

        self::assertSame('set-model', $this->settings()->forFeature('test_write')->getConnection()?->getModel());
    }

    public function testTheDefaultTierWithoutAModelSettingAsksForTheDeclaredModel(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));

        self::assertSame('writer-model', $this->settings()->forFeature('test_write')->getConnection()?->getModel());
    }

    public function testTheStrongerTierAsksForTheProvidersStrongerModel(): void
    {
        $this->providerSettings->set('test_writer', self::KEY, '', 'set-model');
        $this->providerSettings->setStrongModel('test_writer', 'strong-model');
        $this->stored->save(new FeatureSetting('test_write', true, null, null, null, ModelTier::Stronger));

        self::assertSame('strong-model', $this->settings()->forFeature('test_write')->getConnection()?->getModel());
    }

    public function testTheStrongerTierWithoutAStrongerModelAsksForTheDefaultModel(): void
    {
        $this->providerSettings->set('test_writer', self::KEY, '', 'set-model');
        $this->stored->save(new FeatureSetting('test_write', true, null, null, null, ModelTier::Stronger));

        self::assertSame('set-model', $this->settings()->forFeature('test_write')->getConnection()?->getModel());
    }

    public function testASettingThatNamesAProviderIgnoresItsTier(): void
    {
        $this->providerSettings->setStrongModel('test_both', 'both-strong');
        $this->stored->save(new FeatureSetting('test_write', true, 'test_both', null, null, ModelTier::Stronger));

        $connection = $this->settings()->forFeature('test_write')->getConnection();

        self::assertNotNull($connection);
        self::assertSame('test_both', $connection->getProvider()->getCode());
        self::assertSame('both-model', $connection->getModel());
    }

    public function testSwitchingTheAbilitysProviderTakesEveryTieredFeatureToTheNewProvidersModels(): void
    {
        $this->providerSettings->setStrongModel('test_writer', 'writer-strong');
        $this->providerSettings->setStrongModel('test_both', 'both-strong');
        $this->stored->save(new FeatureSetting('test_write', true, null, null, null, ModelTier::Stronger));
        $this->stored->save(new FeatureSetting('test_unlimited', true));
        $before = $this->settings();

        self::assertSame('writer-strong', $before->forFeature('test_write')->getConnection()?->getModel());
        self::assertSame('writer-model', $before->forFeature('test_unlimited')->getConnection()?->getModel());

        $this->module->defaultProviders['writing'] = 'test_both';
        $after = $this->settings();
        $stronger = $after->forFeature('test_write')->getConnection();
        $default = $after->forFeature('test_unlimited')->getConnection();

        self::assertNotNull($stronger);
        self::assertNotNull($default);
        self::assertSame('test_both', $stronger->getProvider()->getCode());
        self::assertSame('both-strong', $stronger->getModel());
        self::assertSame('test_both', $default->getProvider()->getCode());
        self::assertSame('both-model', $default->getModel());
    }

    /**
     * @param string $stored
     * @param int $expected
     */
    #[DataProvider('timeouts')]
    public function testTheConnectionCarriesTheStoresTimeout(string $stored, int $expected): void
    {
        $this->module->timeout = $stored;
        $this->stored->save(new FeatureSetting('test_write', true));

        self::assertSame($expected, $this->settings()->forFeature('test_write')->getConnection()?->getTimeoutSeconds());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function timeouts(): array
    {
        return [
            '10 seconds' => ['10', 10],
            '20 seconds' => ['20', 20],
            '60 seconds' => ['60', 60],
            'nothing stored' => ['', CallLimitsInterface::DEFAULT_TIMEOUT_SECONDS],
            'a stored 0' => ['0', CallLimitsInterface::DEFAULT_TIMEOUT_SECONDS],
            'above the most a request waits' => ['999', CallLimitsInterface::DEFAULT_TIMEOUT_SECONDS],
        ];
    }

    public function testADecisionFeatureMayBeServedByAWritingProviderThatEstimates(): void
    {
        $this->stored->save(new FeatureSetting('test_decide', true, 'test_writer'));

        self::assertSame(
            'test_writer',
            $this->settings()->forFeature('test_decide')->getConnection()?->getProvider()->getCode()
        );
    }

    /**
     * @param array<string, string> $defaultProviders
     */
    #[DataProvider('unservedFeatures')]
    public function testASwitchedOnFeatureNoProviderCanServeIsOnWithoutAConnection(
        array $defaultProviders,
        FeatureSetting $setting
    ): void {
        $this->module->defaultProviders = $defaultProviders;
        $this->stored->plant($setting);

        $settings = $this->settings()->forFeature($setting->getFeatureKey());

        self::assertTrue($settings->isEnabled());
        self::assertNull($settings->getConnection());
        self::assertSame(
            FeatureState::NotConfigured,
            $this->settings()->standing($setting->getFeatureKey())->getStop()
        );
    }

    public function testAProviderTheConnectionRuleRefusesLeavesTheFeatureOnWithoutAConnection(): void
    {
        $this->providerSettings->set('test_writer', self::KEY, 'https://elsewhere.test.example');
        $this->stored->save(new FeatureSetting('test_write', true));

        $settings = $this->settings()->forFeature('test_write');
        $standing = $this->settings()->standing('test_write');

        self::assertTrue($settings->isEnabled());
        self::assertNull($settings->getConnection());
        self::assertSame(FeatureState::NotConfigured, $standing->getStop());
        self::assertSame('test_writer', $standing->getProviderCode());
    }

    public function testAProviderThatRefusedItsKeyStopsTheFeatureAsAKeyRefused(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->health->rows['test_writer'] = '2026-01-01 00:00:00';

        $standing = $this->settings()->standing('test_write');

        self::assertSame(FeatureState::KeyRefused, $standing->getStop());
        self::assertSame('test_writer', $standing->getProviderCode());
        self::assertTrue($standing->getSettings()->isEnabled());
        self::assertNull($this->settings()->forFeature('test_write')->getConnection());
    }

    public function testAnotherRefusalOfARefusedProviderStopsTheFeatureAsNotConfigured(): void
    {
        $this->providerSettings->set('test_writer');
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->health->rows['test_writer'] = '2026-01-01 00:00:00';

        self::assertSame(FeatureState::NotConfigured, $this->settings()->standing('test_write')->getStop());
    }

    #[DataProvider('thresholdSettings')]
    public function testTheThresholdsAreTheStoredPairOnlyWhenItIsUsable(
        string $yesAt,
        string $noAt,
        float $expectedYesAt,
        float $expectedNoAt
    ): void {
        $this->module->yesAt = $yesAt;
        $this->module->noAt = $noAt;

        foreach ([false, true] as $enabled) {
            $this->stored->save(new FeatureSetting('test_decide', $enabled));
            $thresholds = $this->settings()->forFeature('test_decide')->getThresholds();

            self::assertSame($expectedYesAt, $thresholds->getYesAt());
            self::assertSame($expectedNoAt, $thresholds->getNoAt());
        }
    }

    #[DataProvider('dailyLimits')]
    public function testTheDailyLimitIsTheFeaturesElseTheDeclaredDefault(
        string $featureKey,
        ?int $stored,
        int $expected
    ): void {
        foreach ([false, true] as $enabled) {
            $this->stored->save(new FeatureSetting($featureKey, $enabled, null, null, $stored));

            self::assertSame($expected, $this->settings()->forFeature($featureKey)->getDailyLimit());
        }
    }

    public function testTheDailyLimitWithoutAStoredSettingIsTheDeclaredDefault(): void
    {
        self::assertSame(200, $this->settings()->forFeature('test_decide')->getDailyLimit());
        self::assertSame(0, $this->settings()->forFeature('test_unlimited')->getDailyLimit());
    }

    public function testEveryCallBuildsItsOwnConnection(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $settings = $this->settings();

        $first = $settings->forFeature('test_write')->getConnection();
        $this->providerSettings->set('test_writer', 'sk-test-rotated-key');
        $second = $settings->forFeature('test_write')->getConnection();

        self::assertNotNull($first);
        self::assertNotNull($second);
        self::assertNotSame($first, $second);
        self::assertSame('sk-test-rotated-key', $second->getCredential());
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: FeatureSetting}>
     */
    public static function unservedFeatures(): array
    {
        $defaults = ['decision' => 'test_decider', 'writing' => 'test_writer'];

        return [
            'no default provider chosen' => [[], new FeatureSetting('test_write', true)],
            'a default provider without the ability' => [
                ['writing' => 'test_decider'],
                new FeatureSetting('test_write', true),
            ],
            'a chosen provider without the ability' => [
                $defaults,
                new FeatureSetting('test_write', true, 'test_decider'),
            ],
            'a chosen provider no module declares any more' => [
                $defaults,
                new FeatureSetting('test_write', true, 'gone'),
            ],
            'a default provider no module declares any more' => [
                ['writing' => 'gone'],
                new FeatureSetting('test_write', true),
            ],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: float, 3: float}>
     */
    public static function thresholdSettings(): array
    {
        return [
            'a usable pair' => ['0.7', '0.2', 0.7, 0.2],
            'the widest pair' => ['1', '0', 1.0, 0.0],
            'missing' => ['', '', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'one missing' => ['0.7', '', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'swapped' => ['0.15', '0.85', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'equal' => ['0.5', '0.5', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'not numbers' => ['high', 'low', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'yes above 1' => ['1.2', '0.1', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'no below 0' => ['0.9', '-0.1', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
            'infinite' => ['INF', '0.1', ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: int}>
     */
    public static function dailyLimits(): array
    {
        return [
            'the feature setting' => ['test_write', 10, 10],
            'the declared default' => ['test_write', null, 50],
            'the feature setting of 0 stays 0' => ['test_write', 0, 0],
            'a declared default of 0 stays 0' => ['test_unlimited', null, 0],
            'a feature setting over a declared 0' => ['test_unlimited', 30, 30],
        ];
    }

    private function settings(): FeatureSettings
    {
        $providers = self::testProviders();

        return new FeatureSettings(
            self::testFeatures(),
            $this->stored,
            $this->module,
            new DecisionThresholds($this->module, new ThresholdRules(), new ThresholdsFactory()),
            new ProviderEligibility($providers),
            new ConnectionResolver(
                $providers,
                $this->providerSettings,
                new EndpointRules(),
                new ConnectionFactory(),
                new ProviderStatusFactory(),
                new CallLimits($this->module),
                new ProviderHealth($this->health, new Clock(), new UtcCalendar(), new MomentFactory()),
                new EffectiveModel($this->providerSettings)
            ),
            new ResolvedSettingsFactory(),
            $this->providerSettings,
            new FeatureStandingFactory()
        );
    }
}
