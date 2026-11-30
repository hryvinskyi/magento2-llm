<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\DecisionMakerInterface;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\FeatureAvailabilityInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Api\TextWriterInterface;
use Hryvinskyi\Llm\Model\Area\ApplicationCallArea;
use Hryvinskyi\Llm\Model\Area\CallAreaInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Maker\DecisionMaker;
use Hryvinskyi\Llm\Model\Maker\GeneratedDecision;
use Hryvinskyi\Llm\Model\Maker\GeneratedDecisionFactoryAdapter;
use Hryvinskyi\Llm\Model\Maker\GeneratedDecisionFactoryInterface;
use Hryvinskyi\Llm\Model\Maker\TextWriter;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Magento\Framework\App\State;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The two makers through the real container and database: both ports resolve to them, and a decision asked for
 * a feature that is switched on and configured is sent through a protocol adapter declared for the test, counted
 * in today's limit and written to the journal — in the admin and in cron, never in a storefront or web API area,
 * nor while an admin or cron run emulates the storefront.
 *
 * The test declares the provider `test_provider` (decision, protocol `test_protocol`), the feature `test_feature`
 * (decision) and a scripted adapter for `test_protocol` by planting the registries and the protocol pool in the
 * object manager, and takes them out again. Every row is written inside the test's transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class MakersTest extends TestCase
{
    use DeclaresTestProviders;

    private const CREDENTIAL = 'sk-test-credential-m4k3';
    private const ORIGIN = 'https://llm.test.example';

    /**
     * @var ScriptedDecisionProtocol
     */
    private ScriptedDecisionProtocol $protocol;

    protected function setUp(): void
    {
        $this->protocol = $this->newInstance(ScriptedDecisionProtocol::class);
        $this->plant(true);
        $this->connection()->delete($this->table());
    }

    protected function tearDown(): void
    {
        $objectManager = $this->testObjectManager();
        $objectManager->removeSharedInstance(ProtocolPoolInterface::class, true);
        $this->forgetTestProviders();
    }

    public function testBothPortsResolveToTheMakers(): void
    {
        self::assertInstanceOf(DecisionMaker::class, $this->service(DecisionMakerInterface::class));
        self::assertInstanceOf(TextWriter::class, $this->service(TextWriterInterface::class));
        self::assertInstanceOf(ApplicationCallArea::class, $this->service(CallAreaInterface::class));
        self::assertInstanceOf(
            GeneratedDecisionFactoryAdapter::class,
            $this->service(GeneratedDecisionFactoryInterface::class)
        );
    }

    public function testTheGeneratedDecisionIsBuiltOverAWritingProtocol(): void
    {
        $writing = new class implements WritingProtocolInterface {
            public function write(
                ConnectionInterface $connection,
                WritingRequestInterface $request
            ): WritingResultInterface {
                throw new \LogicException('Not called by this test.');
            }
        };

        self::assertInstanceOf(
            GeneratedDecision::class,
            $this->service(GeneratedDecisionFactoryInterface::class)->over($writing)
        );
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/journal/keep_texts', 0),
    ]
    public function testADecisionIsAnsweredCountedAndJournalledWithoutTextsWhenTheyAreNotKept(): void
    {
        $this->switchOn();
        $usedBefore = $this->usedToday();

        $result = $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame(0.9, $result->answer('is_complaint')?->probabilityOf('yes'));
        self::assertFalse($result->isEstimated());
        self::assertSame(1, $this->protocol->calls);
        self::assertSame(self::CREDENTIAL, $this->protocol->lastCredential);
        self::assertSame($usedBefore + 1, $this->usedToday());
        $line = $this->onlyLine();
        self::assertSame('test_feature', $line[CallResource::FEATURE_KEY]);
        self::assertSame('decision', $line[CallResource::ABILITY]);
        self::assertSame('test_provider', $line[CallResource::PROVIDER_CODE]);
        self::assertSame('test-model', $line[CallResource::MODEL]);
        self::assertSame('answered', $line[CallResource::OUTCOME]);
        self::assertSame('1', self::scalar($line[CallResource::REQUESTS]));
        self::assertSame('10', self::scalar($line[CallResource::INPUT_TOKENS]));
        self::assertSame('5', self::scalar($line[CallResource::OUTPUT_TOKENS]));
        self::assertNull($line[CallResource::REQUEST_TEXT]);
        self::assertNull($line[CallResource::ANSWER_TEXT]);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testAnAdaptersReasonReachesTheResultAndTheJournalLine(): void
    {
        $this->switchOn();
        $this->protocol->failWith = 'unauthorized';

        $result = $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('unauthorized', $result->getReason());
        self::assertSame('test_provider', $result->getProvider());
        $line = $this->onlyLine();
        self::assertSame('failed', $line[CallResource::OUTCOME]);
        self::assertSame('unauthorized', $line[CallResource::REASON]);
        self::assertSame('1', self::scalar($line[CallResource::REQUESTS]));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/journal/keep_texts', 1),
    ]
    public function testWithTextsKeptTheLineHoldsWhatWasAskedAndAnswered(): void
    {
        $this->switchOn();

        $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        $line = $this->onlyLine();
        self::assertSame(
            '{"state":"The parcel arrived late.","questions":[{"id":"is_complaint","kind":"yes_no",'
            . '"instructions":"Is it a complaint?"}]}',
            $line[CallResource::REQUEST_TEXT]
        );
        self::assertSame('{"is_complaint":{"yes":0.9}}', $line[CallResource::ANSWER_TEXT]);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testALimitOfOneAnswersOnceAndThenIsOverBudget(): void
    {
        $this->switchOn(1);
        $maker = $this->service(DecisionMakerInterface::class);

        $first = $maker->decide('test_feature', $this->request());
        $second = $maker->decide('test_feature', $this->request());

        self::assertSame(Outcome::Answered, $first->getOutcome());
        self::assertSame(Outcome::OverBudget, $second->getOutcome());
        self::assertSame(1, $this->protocol->calls);
        self::assertSame('answered', $this->onlyLine()[CallResource::OUTCOME]);
    }

    #[
        AppArea('frontend'),
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testTheStorefrontCannotAsk(): void
    {
        $this->assertRefusedInThisArea('frontend');
    }

    #[
        AppArea('webapi_rest'),
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testTheRestApiCannotAsk(): void
    {
        $this->assertRefusedInThisArea('webapi_rest');
    }

    #[
        AppArea('graphql'),
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testGraphQlCannotAsk(): void
    {
        $this->assertRefusedInThisArea('graphql');
    }

    #[
        AppArea('crontab'),
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testCronMayAsk(): void
    {
        $this->enterArea('crontab');
        $this->switchOn();

        $result = $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('answered', $this->onlyLine()[CallResource::OUTCOME]);
    }

    #[
        AppArea('crontab'),
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testCronEmulatingTheStorefrontCannotAskUntilTheEmulationEnds(): void
    {
        $this->enterArea('crontab');
        $this->switchOn();
        $maker = $this->service(DecisionMakerInterface::class);
        $state = $this->service(State::class);

        try {
            $state->emulateAreaCode(
                'frontend',
                fn (): DecisionResultInterface => $maker->decide('test_feature', $this->request())
            );
            self::fail('A call inside an emulation of the storefront must throw.');
        } catch (ForbiddenAreaException $exception) {
            self::assertSame('frontend', $exception->getArea());
        }
        self::assertSame(0, $this->protocol->calls);
        self::assertSame([], $this->lines());

        $result = $maker->decide('test_feature', $this->request());

        self::assertSame('crontab', $state->getAreaCode());
        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame(1, $this->protocol->calls);
        self::assertSame('answered', $this->onlyLine()[CallResource::OUTCOME]);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/provider_test_provider/model', self::CREDENTIAL),
    ]
    public function testAModelFieldHoldingTheKeyLeavesTheProviderUnusableAndNothingCarriesIt(): void
    {
        $this->switchOn();

        $status = $this->service(ProviderStatusInterface::class)->of('test_provider');
        $test = $this->service(ConnectionTesterInterface::class)->test('test_provider');
        $result = $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        self::assertFalse($status->isUsable());
        self::assertSame(ConnectionRefusal::ModelHoldsCredential, $status->getRefusal());
        self::assertSame(ConnectionRefusal::ModelHoldsCredential, $test->getRefusal());
        self::assertSame(
            Outcome::NotConfigured,
            $this->service(FeatureAvailabilityInterface::class)->refusalFor('test_feature')
        );
        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        self::assertSame('', $result->getModel());
        self::assertSame('', $result->getReason());
        self::assertSame(0, $this->protocol->calls);
        self::assertSame([], $this->lines(), 'No journal line is written, so none can hold the key.');
        self::assertStringNotContainsString(self::CREDENTIAL, print_r([$status, $test, $result], true));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testAStoredProviderWhoseModuleWasRemovedIsNotConfigured(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create(
                'test_feature',
                true,
                'test_provider',
                'test-model'
            )
        );
        $this->plant(false);

        $result = $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        self::assertSame(0, $this->protocol->calls);
        self::assertSame([], $this->lines());
    }

    /**
     * A call in the test's area throws before anything is sent, counted or written
     *
     * @param string $area
     * @return void
     */
    private function assertRefusedInThisArea(string $area): void
    {
        $this->enterArea($area);
        $this->switchOn();
        $usedBefore = $this->usedToday();

        try {
            $this->service(DecisionMakerInterface::class)->decide('test_feature', $this->request());
            self::fail(sprintf('A call in the "%s" area must throw.', $area));
        } catch (ForbiddenAreaException $exception) {
            self::assertSame($area, $exception->getArea());
        }
        self::assertSame(0, $this->protocol->calls);
        self::assertSame($usedBefore, $this->usedToday());
        self::assertSame([], $this->lines());
    }

    /**
     * Set the application's area code, as a real request or cron run does when it starts
     *
     * For the web API areas, GraphQL and cron the test framework loads only the area's configuration and leaves
     * the area code unset (its own application state then reports null); the HTTP application and the cron
     * application set it when they launch. A test of those areas does what they do, so the code under test reads
     * the area a real run would report.
     *
     * @param string $area
     * @return void
     */
    private function enterArea(string $area): void
    {
        $state = $this->service(State::class);
        if ($state->getAreaCode() !== $area) {
            $state->setAreaCode($area);
        }
        self::assertSame($area, $state->getAreaCode());
    }

    /**
     * Plant the test's registries and protocol pool, with or without the provider
     *
     * @param bool $withProvider
     * @return void
     */
    private function plant(bool $withProvider): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => $withProvider ? [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'test-model',
            ],
        ] : []]);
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
     * Switch the test feature on, with a daily limit when one is given
     *
     * @param int|null $dailyLimit
     * @return void
     */
    private function switchOn(?int $dailyLimit = null): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create(
                'test_feature',
                true,
                null,
                null,
                $dailyLimit
            )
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
     * Attempts the test feature counted today
     *
     * @return int
     */
    private function usedToday(): int
    {
        return $this->service(BudgetInterface::class)->usedToday('test_feature');
    }

    /**
     * Every journal line
     *
     * @return list<array<mixed>>
     */
    private function lines(): array
    {
        $rows = [];
        foreach ($this->connection()->fetchAll($this->connection()->select()->from($this->table())) as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * The one journal line of the test
     *
     * @return array<mixed>
     */
    private function onlyLine(): array
    {
        $rows = $this->lines();
        self::assertCount(1, $rows, 'Expected exactly one journal line.');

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

    /**
     * The journal's table
     *
     * @return string
     */
    private function table(): string
    {
        return $this->service(CallResource::class)->getMainTable();
    }
}
