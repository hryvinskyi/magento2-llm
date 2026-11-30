<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderStatusFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureAvailabilityInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\FeatureSettingsInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Config\Backend\Credential;
use Hryvinskyi\Llm\Model\Config\Backend\Endpoint;
use Hryvinskyi\Llm\Model\Config\Backend\Thresholds;
use Hryvinskyi\Llm\Model\Config\Source\DecisionProviders;
use Hryvinskyi\Llm\Model\Config\Source\WritingProviders;
use Hryvinskyi\Llm\Model\Connection\ProviderStatus;
use Hryvinskyi\Llm\Model\Data\Factory\FeatureSettingFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ProviderStatusFactoryAdapter;
use Hryvinskyi\Llm\Model\Feature\FeatureAvailability;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRepository;
use Hryvinskyi\Llm\Model\Settings\ConfigModuleSettings;
use Hryvinskyi\Llm\Model\Settings\ConfigProviderSettings;
use Hryvinskyi\Llm\Model\Settings\FeatureSettings;
use Hryvinskyi\Llm\Model\Settings\ModuleSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every port of the settings resolves through the real container, the factories build real values, the shipped
 * defaults are in place, and with the module off every feature is off
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class LlmSettingsWiringTest extends TestCase
{
    use DeclaresTestProviders;

    protected function setUp(): void
    {
        $this->declareTestProviders();
    }

    protected function tearDown(): void
    {
        $this->forgetTestProviders();
    }

    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testEveryPortResolvesToItsImplementation(string $port, string $implementation): void
    {
        self::assertInstanceOf($implementation, $this->service($port));
    }

    /**
     * @param class-string $backendModel
     */
    #[DataProvider('backendModels')]
    public function testEveryBackendModelIsBuiltWithItsCollaborators(string $backendModel): void
    {
        self::assertInstanceOf($backendModel, $this->newInstance($backendModel));
    }

    public function testTheFactoriesBuildRealValues(): void
    {
        $setting = $this->service(FeatureSettingFactoryInterface::class)->create('test_write', true);
        $chosen = $this->service(FeatureSettingFactoryInterface::class)
            ->create('test_write', true, 'test_provider', 'm-1', 0);
        $usable = $this->service(ProviderStatusFactoryInterface::class)->create(true, '', 'https://llm.test.example');
        $refused = $this->service(ProviderStatusFactoryInterface::class)->create(
            false,
            '',
            '',
            ConnectionRefusal::NoEndpoint
        );

        self::assertNull($setting->getProviderCode());
        self::assertNull($setting->getModel());
        self::assertNull($setting->getDailyLimit());
        self::assertSame('test_provider', $chosen->getProviderCode());
        self::assertSame(0, $chosen->getDailyLimit());
        self::assertTrue($usable->isUsable());
        self::assertNull($usable->getRefusal());
        self::assertSame(ConnectionRefusal::NoEndpoint, $refused->getRefusal());
    }

    public function testTheShippedDefaultsAreInPlace(): void
    {
        $config = $this->service(ScopeConfigInterface::class);

        self::assertSame('0.85', $config->getValue('hryvinskyi_llm/decision/yes_at'));
        self::assertSame('0.15', $config->getValue('hryvinskyi_llm/decision/no_at'));
        self::assertEmpty($config->getValue('hryvinskyi_llm/decision/provider'));
        self::assertEmpty($config->getValue('hryvinskyi_llm/writing/provider'));
        self::assertFalse($config->isSetFlag('hryvinskyi_llm/general/enabled'));
    }

    public function testTheProviderListsShowTheDeclaredProviders(): void
    {
        $decision = array_column($this->service(DecisionProviders::class)->toOptionArray(), 'value');
        $writing = array_column($this->service(WritingProviders::class)->toOptionArray(), 'value');

        self::assertSame(['', 'test_decider', 'test_provider', 'test_custom'], $decision);
        self::assertSame(['', 'test_provider', 'test_custom'], $writing);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 0),
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', 'sk-test-credential-off0'),
    ]
    public function testWithTheModuleOffEveryFeatureIsOff(): void
    {
        $repository = $this->service(FeatureSettingRepositoryInterface::class);
        $factory = $this->service(FeatureSettingFactoryInterface::class);
        $repository->save($factory->create('test_write', true));
        $repository->save($factory->create('test_decide', true, 'test_decider'));

        foreach (['test_write', 'test_decide'] as $featureKey) {
            $refusal = $this->service(FeatureAvailabilityInterface::class)->refusalFor($featureKey);
            self::assertSame(Outcome::Off, $refusal);
            self::assertFalse($this->service(FeatureSettingsInterface::class)->forFeature($featureKey)->isEnabled());
        }
    }

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function ports(): array
    {
        return [
            'feature settings' => [FeatureSettingsInterface::class, FeatureSettings::class],
            'feature availability' => [FeatureAvailabilityInterface::class, FeatureAvailability::class],
            'feature setting repository' => [FeatureSettingRepositoryInterface::class, FeatureSettingRepository::class],
            'feature setting factory' => [FeatureSettingFactoryInterface::class, FeatureSettingFactoryAdapter::class],
            'provider status' => [ProviderStatusInterface::class, ProviderStatus::class],
            'provider status factory' => [ProviderStatusFactoryInterface::class, ProviderStatusFactoryAdapter::class],
            'provider settings' => [ProviderSettingsInterface::class, ConfigProviderSettings::class],
            'module settings' => [ModuleSettingsInterface::class, ConfigModuleSettings::class],
        ];
    }

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function backendModels(): array
    {
        return [
            'credential' => [Credential::class],
            'endpoint' => [Endpoint::class],
            'thresholds' => [Thresholds::class],
        ];
    }
}
