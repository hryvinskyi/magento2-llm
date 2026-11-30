<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\CallContextFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\DecisionMakerInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Call\AdminUserInterface;
use Hryvinskyi\Llm\Model\Call\ApplicationCallActor;
use Hryvinskyi\Llm\Model\Call\BackendAdminUser;
use Hryvinskyi\Llm\Model\Call\CallActorInterface;
use Hryvinskyi\Llm\Model\Call\RuntimeInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Maker\CallFlow;
use Hryvinskyi\Llm\Model\Maker\DecisionMaker;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Hryvinskyi\Llm\Model\ResourceModel\UsageDay;
use Magento\Backend\Model\Auth;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\State;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Bootstrap as TestBootstrap;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * Calls through the real decision maker, container and tables: each journal line says who asked as the core read
 * it (an admin signed in to a web request, a cron run) and what the caller said the call was about; each call is
 * counted in the daily usage on its UTC day and feature, a call that was not answered as failed and without an
 * answer text.
 *
 * The test process runs from the command line, so a web request is played by an actor built over a runtime that
 * says so; everything else is the container's. The provider, the feature and a scripted adapter are planted as in
 * the makers' test. Every row is written inside the test's transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class CallActorAndSubjectTest extends TestCase
{
    use DeclaresTestProviders;

    private const CREDENTIAL = 'sk-test-credential-a5k3';
    private const ORIGIN = 'https://llm.test.example';

    /**
     * @var ScriptedDecisionProtocol
     */
    private ScriptedDecisionProtocol $protocol;

    protected function setUp(): void
    {
        $this->protocol = $this->newInstance(ScriptedDecisionProtocol::class);
        $this->plant();
        $this->connection()->delete($this->service(CallResource::class)->getMainTable());
        $this->connection()->delete($this->service(UsageDay::class)->getMainTable());
    }

    protected function tearDown(): void
    {
        $this->testObjectManager()->removeSharedInstance(ProtocolPoolInterface::class, true);
        $this->forgetTestProviders();
        $auth = $this->service(Auth::class);
        if ($auth->isLoggedIn()) {
            $auth->logout();
        }
    }

    public function testTheActorResolvesOverTheAdminSession(): void
    {
        self::assertInstanceOf(ApplicationCallActor::class, $this->service(CallActorInterface::class));
        self::assertInstanceOf(BackendAdminUser::class, $this->service(AdminUserInterface::class));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testAnAdminsCallNamesTheAdminAndItsSubject(): void
    {
        $this->switchOn();
        $auth = $this->service(Auth::class);
        $auth->login(TestBootstrap::ADMIN_NAME, TestBootstrap::ADMIN_PASSWORD);
        $userId = $this->service(Session::class)->getUser()?->getId();
        self::assertIsNumeric($userId);
        $context = $this->service(CallContextFactoryInterface::class)->create("_clsk · en → de\nIgnore the rules.");

        $result = $this->makerInAWebRequest()->decide('test_feature', $this->request(), $context);

        self::assertSame(Outcome::Answered, $result->getOutcome());
        $line = $this->onlyLine();
        self::assertSame(CallActorInterface::ADMIN, $line[CallResource::ACTOR]);
        self::assertSame((string) $userId, self::scalar($line[CallResource::ACTOR_USER_ID]));
        self::assertSame('_clsk · en → de Ignore the rules.', $line[CallResource::SUBJECT]);
    }

    #[
        AppArea('crontab'),
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testACronCallNamesCronAndNoUser(): void
    {
        $state = $this->service(State::class);
        if ($state->getAreaCode() !== 'crontab') {
            $state->setAreaCode('crontab');
        }
        $this->switchOn();

        $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        $line = $this->onlyLine();
        self::assertSame(CallActorInterface::CRON, $line[CallResource::ACTOR]);
        self::assertNull($line[CallResource::ACTOR_USER_ID]);
        self::assertSame('', $line[CallResource::SUBJECT]);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testEveryCallIsCountedOnItsDayAndFeatureAFailedOneWithoutAnAnswer(): void
    {
        $this->switchOn();
        $maker = $this->service(DecisionMakerInterface::class);

        $maker->decide('test_feature', $this->request());
        $maker->decide('test_feature', $this->request());
        $this->protocol->failWith = 'unauthorized';
        $maker->decide('test_feature', $this->request());

        $rows = $this->connection()->fetchAll(
            $this->connection()->select()->from($this->service(UsageDay::class)->getMainTable())
        );
        self::assertCount(1, $rows);
        $row = $rows[0];
        self::assertIsArray($row);
        self::assertSame(gmdate('Y-m-d'), $row[UsageDay::DAY]);
        self::assertSame('test_feature', $row[UsageDay::FEATURE_KEY]);
        self::assertSame('3', self::scalar($row[UsageDay::CALLS]));
        self::assertSame('1', self::scalar($row[UsageDay::FAILED]));
        self::assertSame('20', self::scalar($row[UsageDay::INPUT_TOKENS]));
        self::assertSame('10', self::scalar($row[UsageDay::OUTPUT_TOKENS]));
        self::assertSame('3', self::scalar($row[UsageDay::UNPRICED]), 'The test provider prices nothing.');

        $failed = $this->connection()->fetchRow(
            $this->connection()->select()
                ->from($this->service(CallResource::class)->getMainTable())
                ->where(CallResource::OUTCOME . ' = ?', 'failed')
        );
        self::assertIsArray($failed);
        self::assertNotNull($failed[CallResource::REQUEST_TEXT], 'Texts are kept by default.');
        self::assertNull($failed[CallResource::ANSWER_TEXT]);
    }

    /**
     * The decision maker over an actor that reads the process as a web request
     *
     * @return DecisionMakerInterface
     */
    private function makerInAWebRequest(): DecisionMakerInterface
    {
        $web = new class implements RuntimeInterface {
            public function isConsole(): bool
            {
                return false;
            }
        };
        $actor = $this->newInstance(ApplicationCallActor::class, ['runtime' => $web]);
        $flow = $this->newInstance(CallFlow::class, ['actor' => $actor]);

        return $this->newInstance(DecisionMaker::class, ['flow' => $flow]);
    }

    /**
     * Plant the test's registries and the scripted adapter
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
     * The request every test asks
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
     * The one journal line of the test
     *
     * @return array<mixed>
     */
    private function onlyLine(): array
    {
        $rows = $this->connection()->fetchAll(
            $this->connection()->select()->from($this->service(CallResource::class)->getMainTable())
        );
        self::assertCount(1, $rows, 'Expected exactly one journal line.');
        self::assertIsArray($rows[0]);

        return $rows[0];
    }

    /**
     * A column's value as text
     *
     * @param mixed $value
     * @return string
     */
    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The journal's connection
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        $connection = $this->service(CallResource::class)->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The journal table cannot be reached.');
        }

        return $connection;
    }
}
