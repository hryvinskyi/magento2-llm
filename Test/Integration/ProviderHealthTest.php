<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\DecisionMakerInterface;
use Hryvinskyi\Llm\Api\FeatureAvailabilityInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;
use Hryvinskyi\Llm\Api\Protocol\FeatureSettingsInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Clock\MomentFactoryInterface;
use Hryvinskyi\Llm\Model\Config\Backend\Credential;
use Hryvinskyi\Llm\Model\Data\FeatureStateValue;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Feature\FeatureStateFactoryInterface;
use Hryvinskyi\Llm\Model\Feature\FeatureStateReader;
use Hryvinskyi\Llm\Model\Health\ProviderHealthInterface;
use Hryvinskyi\Llm\Model\Health\ProviderHealthStoreInterface;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Hryvinskyi\Llm\Model\ResourceModel\ProviderHealth as ProviderHealthResource;
use Hryvinskyi\Llm\Model\Settings\FeatureSettings;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingFactoryInterface;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * A refused key pauses its provider through the real container and database: the call that is refused marks it,
 * the next call sends nothing and ends `not_configured · credential_refused`, the feature's state says
 * `key_refused` since the first refusal, and saving a key through the configuration save ends the pause.
 *
 * The test declares the provider `test_provider` (decision, protocol `test_protocol`), the feature `test_feature`
 * (decision) and a scripted adapter for `test_protocol` by planting the registries and the protocol pool in the
 * object manager, and takes them out again. Every row is written inside the test's transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class ProviderHealthTest extends TestCase
{
    use DeclaresTestProviders;

    private const CREDENTIAL = 'sk-test-credential-h3a1';
    private const NEW_CREDENTIAL = 'sk-test-credential-h3a2';
    private const ORIGIN = 'https://llm.test.example';
    private const CREDENTIAL_PATH = 'hryvinskyi_llm/provider_test_provider/credential';

    /**
     * @var ScriptedDecisionProtocol
     */
    private ScriptedDecisionProtocol $protocol;

    /**
     * @var list<string>
     */
    private array $invalidatedBefore = [];

    protected function setUp(): void
    {
        $this->protocol = $this->newInstance(ScriptedDecisionProtocol::class);
        $this->plant();
        $this->invalidatedBefore = array_keys($this->service(TypeListInterface::class)->getInvalidated());
        $this->connection()->delete($this->table());
        $this->connection()->delete($this->service(CallResource::class)->getMainTable());
    }

    protected function tearDown(): void
    {
        $cacheTypes = $this->service(TypeListInterface::class);
        foreach (array_keys($cacheTypes->getInvalidated()) as $type) {
            if (!in_array($type, $this->invalidatedBefore, true)) {
                $cacheTypes->cleanType($type);
            }
        }
        $this->testObjectManager()->removeSharedInstance(ProtocolPoolInterface::class, true);
        $this->forgetTestProviders();
    }

    public function testTheHealthAndTheStatesResolveThroughTheContainer(): void
    {
        self::assertInstanceOf(FeatureStateReader::class, $this->service(FeatureStateReaderInterface::class));
        self::assertInstanceOf(ProviderHealthResource::class, $this->service(ProviderHealthStoreInterface::class));
        self::assertSame(
            $this->service(FeatureSettingsInterface::class),
            $this->service(FeatureStandingsInterface::class)
        );
        self::assertInstanceOf(FeatureSettings::class, $this->service(FeatureStandingsInterface::class));

        $moment = $this->service(MomentFactoryInterface::class)->create(1773565500);
        self::assertSame('2026-03-15 09:05:00', $moment->format('Y-m-d H:i:s'));
        self::assertSame('+00:00', $moment->getTimezone()->getName());

        $states = $this->service(FeatureStateFactoryInterface::class);
        $available = $states->create(FeatureState::Available);
        self::assertInstanceOf(FeatureStateValue::class, $available);
        self::assertNull($available->getSince());
        self::assertNull($available->getUntil());
        self::assertSame($moment, $states->create(FeatureState::KeyRefused, $moment)->getSince());
        self::assertSame($moment, $states->create(FeatureState::DailyLimitReached, null, $moment)->getUntil());
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testAServedFeaturesStandingCarriesNoStop(): void
    {
        $this->switchOn();

        $standing = $this->service(FeatureStandingsInterface::class)->standing('test_feature');

        self::assertNull($standing->getStop());
        self::assertSame('test_provider', $standing->getProviderCode());
        self::assertSame(
            $standing->getSettings(),
            $this->service(FeatureStandingFactoryInterface::class)->create(
                $standing->getSettings(),
                'test_provider'
            )->getSettings()
        );
    }

    public function testTheStoreKeepsTheFirstRefusalUntilItIsCleared(): void
    {
        $store = $this->service(ProviderHealthStoreInterface::class);

        $store->markRefused('test_provider', '2026-03-15 09:05:00');
        $store->markRefused('test_provider', '2026-03-15 13:40:00');
        $store->markRefused('other_provider', '2026-03-14 00:00:00');

        self::assertSame(1773565500, $store->refusedSince('test_provider'));
        self::assertSame(
            ['other_provider' => 1773446400, 'test_provider' => 1773565500],
            $this->sorted($store->refused())
        );
        $store->clear('test_provider');
        self::assertNull($store->refusedSince('test_provider'));
        self::assertSame(['other_provider' => 1773446400], $store->refused());
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testARefusedKeyPausesItsProviderUntilAKeyIsSavedThroughTheConfiguration(): void
    {
        $this->switchOn();
        $this->protocol->failWith = 'unauthorized';
        $maker = $this->service(DecisionMakerInterface::class);

        $refused = $maker->decide('test_feature', $this->request());
        $paused = $maker->decide('test_feature', $this->request());

        self::assertSame(Outcome::Failed, $refused->getOutcome());
        self::assertSame('unauthorized', $refused->getReason());
        self::assertSame(Outcome::NotConfigured, $paused->getOutcome());
        self::assertSame('credential_refused', $paused->getReason());
        self::assertSame(1, $this->protocol->calls, 'The paused call sent nothing.');
        self::assertCount(1, $this->journalLines(), 'The paused call wrote no journal line.');
        self::assertSame(
            ConnectionRefusal::CredentialRefused,
            $this->service(ProviderStatusInterface::class)->of('test_provider')->getRefusal()
        );
        self::assertNotNull($this->service(ProviderHealthInterface::class)->refusedSince('test_provider'));

        $this->saveKey(self::NEW_CREDENTIAL);
        $this->protocol->failWith = '';
        $answered = $maker->decide('test_feature', $this->request());

        self::assertSame(Outcome::Answered, $answered->getOutcome());
        self::assertSame(2, $this->protocol->calls);
        self::assertNull($this->service(ProviderHealthInterface::class)->refusedSince('test_provider'));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testTheFeaturesStateIsKeyRefusedSinceTheFirstRefusal(): void
    {
        $this->switchOn();
        $store = $this->service(ProviderHealthStoreInterface::class);
        $store->markRefused('test_provider', '2026-03-15 09:05:00');
        $store->markRefused('test_provider', '2026-03-15 13:40:00');

        $state = $this->service(FeatureStateReaderInterface::class)->of('test_feature');

        self::assertSame(FeatureState::KeyRefused, $state->getState());
        self::assertSame(1773565500, $state->getSince()?->getTimestamp());
        self::assertNull($state->getUntil());
        self::assertSame(
            Outcome::NotConfigured,
            $this->service(FeatureAvailabilityInterface::class)->refusalFor('test_feature')
        );
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testAServedFeatureIsAvailableAndTheOffSwitchesAreToldApart(): void
    {
        $reader = $this->service(FeatureStateReaderInterface::class);
        self::assertSame(FeatureState::FeatureOff, $reader->of('test_feature')->getState());

        $this->switchOn();
        self::assertSame(FeatureState::Available, $reader->of('test_feature')->getState());
        self::assertNull($this->service(FeatureAvailabilityInterface::class)->refusalFor('test_feature'));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 0),
    ]
    public function testWhileTheModuleIsOffEveryFeatureSaysSoAndACallNamesIt(): void
    {
        $this->switchOn();

        $result = $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        self::assertSame(
            FeatureState::ModuleOff,
            $this->service(FeatureStateReaderInterface::class)->of('test_feature')->getState()
        );
        self::assertSame(Outcome::Off, $result->getOutcome());
        self::assertSame('module_off', $result->getReason());
        self::assertSame(0, $this->protocol->calls);
    }

    public function testTheListenerInThePoolMarksAndClearsAProvider(): void
    {
        $listeners = $this->service(CallListeners::class);
        $records = $this->service(CallRecordFactoryInterface::class);
        $usage = $this->service(UsageFactoryInterface::class)->create(0, 0, 1);
        $health = $this->service(ProviderHealthInterface::class);

        $listeners->notify($records->create(
            'test_feature',
            Ability::Decision,
            Outcome::Failed,
            $usage,
            120,
            'test_provider',
            'test-model',
            'unauthorized'
        ));
        self::assertNotNull($health->refusedSince('test_provider'));

        $listeners->notify($records->create(
            'test_feature',
            Ability::Decision,
            Outcome::Answered,
            $usage,
            120,
            'test_provider',
            'test-model'
        ));
        self::assertNull($health->refusedSince('test_provider'));
    }

    /**
     * Plant the test provider, the test feature and the scripted adapter
     *
     * @return void
     */
    private function plant(): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'test-model',
            ],
        ]]);
        $features = $objectManager->create(FeatureRegistry::class, ['features' => [
            'test_feature' => $objectManager->create(Feature::class, [
                'key' => 'test_feature',
                'label' => 'Test feature',
                'ability' => 'decision',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test text leaves the store.',
            ]),
        ]]);
        $pool = $objectManager->create(ProtocolPool::class, [
            'decisionProtocols' => ['test_protocol' => $this->protocol],
            'writingProtocols' => [],
        ]);
        $this->forgetHoldersOfRegistries();
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($features, FeatureRegistryInterface::class, true);
        $objectManager->addSharedInstance($pool, ProtocolPoolInterface::class, true);
    }

    /**
     * Switch the test feature on
     *
     * @return void
     */
    private function switchOn(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create('test_feature', true)
        );
    }

    /**
     * Save a key as the settings form does: through its backend model, with the group's endpoint beside it
     *
     * @param string $key
     * @return void
     */
    private function saveKey(#[\SensitiveParameter] string $key): void
    {
        $credential = $this->newInstance(Credential::class);
        $credential->addData([
            'path' => self::CREDENTIAL_PATH,
            'value' => $key,
            'scope' => 'default',
            'scope_id' => 0,
            'field' => 'credential',
            'fieldset_data' => ['credential' => $key, 'endpoint' => ''],
        ]);
        $credential->save();
    }

    /**
     * The request every call asks
     *
     * @return DecisionRequestInterface
     */
    private function request(): DecisionRequestInterface
    {
        return $this->service(DecisionRequestFactoryInterface::class)->create('The parcel arrived late.', [
            $this->service(QuestionFactoryInterface::class)->yesNo('is_complaint', 'Is it a complaint?'),
        ]);
    }

    /**
     * Every journal line
     *
     * @return list<array<mixed>>
     */
    private function journalLines(): array
    {
        $connection = $this->connection();
        $rows = [];
        $select = $connection->select()->from($this->service(CallResource::class)->getMainTable());
        foreach ($connection->fetchAll($select) as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * Refusals in the order of their provider codes
     *
     * @param array<string, int> $refused
     * @return array<string, int>
     */
    private function sorted(array $refused): array
    {
        ksort($refused);

        return $refused;
    }

    /**
     * The health's connection
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        $connection = $this->service(ProviderHealthResource::class)->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The providers\' health table cannot be reached.');
        }

        return $connection;
    }

    /**
     * The health's table
     *
     * @return string
     */
    private function table(): string
    {
        return $this->service(ProviderHealthResource::class)->getMainTable();
    }
}
