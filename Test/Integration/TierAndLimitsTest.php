<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\FeaturePresentationsInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\ModelPricesInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\TextWriterInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\FeatureSetting as FeatureSettingResource;
use Hryvinskyi\Llm\Model\Settings\CallLimits;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The limits of a call, a feature's model tier and a feature's presentation through the real container and
 * database.
 *
 * The test declares the provider `test_tiered` (writing, protocol `test_protocol`) and the feature
 * `test_tiered_write` (writing) by planting the registries and a recording adapter in the object manager, and takes
 * them out again. Every row is written inside the test's transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class TierAndLimitsTest extends TestCase
{
    use DeclaresTestProviders;

    private const CREDENTIAL = 'sk-test-credential-t13r';
    private const ORIGIN = 'https://tiered.test.example';
    private const FEATURE = 'test_tiered_write';

    /**
     * @var RecordingWritingProtocol
     */
    private RecordingWritingProtocol $protocol;

    protected function setUp(): void
    {
        $this->protocol = $this->newInstance(RecordingWritingProtocol::class);
        $this->plant();
    }

    protected function tearDown(): void
    {
        $objectManager = $this->testObjectManager();
        $objectManager->removeSharedInstance(ProtocolPoolInterface::class, true);
        $objectManager->removeSharedInstance(FeaturePresentations::class);
        $objectManager->removeSharedInstance(ModelPrices::class);
        $this->forgetTestProviders();
    }

    public function testTheNewPortsResolveToTheirImplementations(): void
    {
        self::assertInstanceOf(CallLimits::class, $this->service(CallLimitsInterface::class));
        self::assertInstanceOf(ModelPrices::class, $this->service(ModelPricesInterface::class));
        self::assertInstanceOf(FeaturePresentations::class, $this->service(FeaturePresentationsInterface::class));
    }

    public function testACleanInstallWaitsTwentySecondsAndAllowsFourHundredTokens(): void
    {
        $limits = $this->service(CallLimitsInterface::class);

        self::assertSame(20, $limits->timeoutSeconds());
        self::assertSame(400, $limits->outputCeiling());
    }

    public function testTheFeatureTableRoundTripsTheTier(): void
    {
        $repository = $this->service(FeatureSettingRepositoryInterface::class);
        $repository->save($this->service(FeatureSettingFactoryInterface::class)->create(
            self::FEATURE,
            true,
            null,
            null,
            null,
            ModelTier::Stronger
        ));

        self::assertSame(ModelTier::Stronger, $repository->get(self::FEATURE)->getTier());
    }

    public function testARowWithoutATierAndARowWithAnUnknownTierReadAsDefault(): void
    {
        $resource = $this->service(FeatureSettingResource::class);
        $connection = $resource->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The feature settings table cannot be reached.');
        }
        $connection->insert($resource->getMainTable(), [
            FeatureSettingResource::FEATURE_KEY => self::FEATURE,
            FeatureSettingResource::IS_ENABLED => 1,
        ]);
        $repository = $this->service(FeatureSettingRepositoryInterface::class);

        self::assertSame(ModelTier::Default, $repository->get(self::FEATURE)->getTier());

        $connection->update(
            $resource->getMainTable(),
            [FeatureSettingResource::TIER => 'enormous'],
            [FeatureSettingResource::FEATURE_KEY . ' = ?' => self::FEATURE]
        );
        $unknownTier = $repository->all()[self::FEATURE] ?? null;

        self::assertNotNull($unknownTier);
        self::assertSame(ModelTier::Default, $unknownTier->getTier());
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_tiered'),
        Config('hryvinskyi_llm/provider_test_tiered/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_tiered/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/provider_test_tiered/strong_model', 'tiered-strong'),
        Config('hryvinskyi_llm/limits/timeout', '60'),
        Config('hryvinskyi_llm/limits/max_output_tokens', '200'),
    ]
    public function testAStrongerFeatureReachesTheAdapterWithTheStrongerModelTheTimeoutAndTheCap(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create(
                self::FEATURE,
                true,
                null,
                null,
                null,
                ModelTier::Stronger
            )
        );

        $result = $this->service(TextWriterInterface::class)->write(
            self::FEATURE,
            $this->service(WritingRequestFactoryInterface::class)->create(
                'Summarise the message.',
                'The parcel arrived late.',
                null,
                2000
            )
        );

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame(1, $this->protocol->calls);
        self::assertSame('tiered-strong', $this->protocol->lastModel);
        self::assertSame(60, $this->protocol->lastTimeoutSeconds);
        self::assertSame(200, $this->protocol->lastMaxOutputTokens);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_tiered'),
        Config('hryvinskyi_llm/provider_test_tiered/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_tiered/credential_origin', self::ORIGIN),
    ]
    public function testAStrongerFeatureWithoutAStrongerModelAsksForTheDefaultModel(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create(
                self::FEATURE,
                true,
                null,
                null,
                null,
                ModelTier::Stronger
            )
        );

        $this->service(TextWriterInterface::class)->write(
            self::FEATURE,
            $this->service(WritingRequestFactoryInterface::class)->create('Summarise.', 'Late parcel.')
        );

        self::assertSame('tiered-model', $this->protocol->lastModel);
        self::assertSame(CallLimitsInterface::DEFAULT_TIMEOUT_SECONDS, $this->protocol->lastTimeoutSeconds);
    }

    public function testAFeaturePresentationIsReadFromItsDeclarationInTheContainer(): void
    {
        $presentation = $this->service(FeaturePresentationsInterface::class)->of(self::FEATURE);

        self::assertSame('Test product', $presentation->getModuleLabel());
        self::assertSame('auto_awesome', $presentation->getIcon());
        self::assertSame(['Test form'], $presentation->getPlaces());
        self::assertSame(FeatureTrigger::Background, $presentation->getTrigger());
        self::assertSame(120, $presentation->getTypicalInputTokens());
        self::assertSame('test_module/form/edit', $presentation->getTryLink()?->getRoute());
    }

    /**
     * Plant the test provider, the test feature and the recording adapter
     *
     * @return void
     */
    private function plant(): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_tiered' => [
                'label' => 'Test tiered provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'tiered-model',
            ],
        ]]);
        $features = $objectManager->create(FeatureRegistry::class, ['features' => [
            self::FEATURE => $objectManager->create(Feature::class, [
                'key' => self::FEATURE,
                'label' => 'Test tiered write',
                'ability' => 'writing',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test text leaves the store.',
                'moduleLabel' => 'Test product',
                'icon' => 'auto_awesome',
                'places' => ['form' => 'Test form'],
                'trigger' => 'background',
                'typicalInputTokens' => 120,
                'tryRoute' => 'test_module/form/edit',
                'tryLabel' => 'Open the test form',
            ]),
        ]]);
        $pool = $objectManager->create(ProtocolPool::class, [
            'decisionProtocols' => [],
            'writingProtocols' => ['test_protocol' => $this->protocol],
        ]);
        $this->forgetHoldersOfRegistries();
        $objectManager->removeSharedInstance(FeaturePresentations::class);
        $objectManager->removeSharedInstance(ModelPrices::class);
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($features, FeatureRegistryInterface::class, true);
        $objectManager->addSharedInstance($pool, ProtocolPoolInterface::class, true);
    }
}
