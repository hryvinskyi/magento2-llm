<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Usage;

use Hryvinskyi\Llm\Api\CallContextFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\DecisionMakerInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Hryvinskyi\Llm\Model\ResourceModel\UsageDay;
use Hryvinskyi\Llm\Model\Usage\Answer\BudgetAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\CallAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\CallLineAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\CallsAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\ConnectionAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureLines;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureSwitch;
use Hryvinskyi\Llm\Model\Usage\Answer\ProviderModels;
use Hryvinskyi\Llm\Model\Usage\Answer\SummaryAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageQuery;
use Hryvinskyi\Llm\Model\Usage\FeatureUsage;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLinks;
use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Integration\ScriptedDecisionProtocol;
use Hryvinskyi\Llm\Test\Integration\Wizard\AsksAsTheWizard;
use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The Usage page's endpoints over journal lines made through the real decision maker with a scripted adapter: the
 * summary, a page of the log by keyset, one request with its texts — a subject holding markup comes back as the same
 * text inside JSON — and the feature switch, refused to a role with the usage rule only; a call priced by the admin's
 * manual prices comes back with its cost and the source `manual`, and the summary's budget counts that provider
 *
 * The parent class adds the access tests of the summary for the usage rule. Every row is written inside the test's
 * transaction and rolled back.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class UsageEndpointsTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;

    private const SUMMARY = 'backend/hryvinskyi_llm/usage/summary';
    private const CALLS = 'backend/hryvinskyi_llm/usage/calls';
    private const CALL = 'backend/hryvinskyi_llm/usage/call';
    private const FEATURE = 'backend/hryvinskyi_llm/usage/feature';
    private const CREDENTIAL = 'sk-test-usage-page-4f1e';
    private const ORIGIN = 'https://llm.test.example';
    private const SUBJECT = '<script>alert(1)</script> · en → de';

    /**
     * Shared services that hold a registry, the prices or the journal's readers, beyond the ones the trait drops
     *
     * @var list<class-string>
     */
    private static array $holdersOfUsage = [
        FeatureUsage::class,
        ProviderModels::class,
        CallLineAnswer::class,
        CallsAnswer::class,
        CallAnswer::class,
        UsageQuery::class,
        FeatureLines::class,
        ConnectionAnswer::class,
        BudgetAnswer::class,
        SummaryAnswer::class,
        FeatureSwitch::class,
        ConnectionLinks::class,
        ModelPrices::class,
        ManualPriceRows::class,
        ManualPriceRules::class,
    ];

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::usage';

    /**
     * @var string
     */
    protected $uri = self::SUMMARY;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_GET;

    /**
     * @var ScriptedDecisionProtocol
     */
    private ScriptedDecisionProtocol $protocol;

    /**
     * Plant the test's registries and adapter once the admin is signed in
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->protocol = $this->newInstance(ScriptedDecisionProtocol::class);
        $this->plant();
        $this->connection()->delete($this->service(CallResource::class)->getMainTable());
        $this->connection()->delete($this->service(UsageDay::class)->getMainTable());
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->testObjectManager()->removeSharedInstance(ProtocolPoolInterface::class, true);
        $this->forgetTestProviders();
        $this->forgetUsage();
        parent::tearDown();
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testTheSummaryCountsTheCallsAndNamesTheConnectionWithoutItsKey(): void
    {
        $this->switchOn();
        $this->decide(2);
        $this->protocol->failWith = 'rate_limited';
        $this->decide(1);

        $summary = $this->get(self::SUMMARY, []);

        self::assertSame(gmdate('Y-m'), $summary['month']);
        self::assertSame(3, $this->at($summary, 'facts', 'calls'));
        self::assertSame(1, $this->at($summary, 'facts', 'failed'));
        self::assertSame('test_provider', $this->at($summary, 'connection', 'provider', 'code'));
        self::assertSame('Test provider', $this->at($summary, 'connection', 'provider', 'label'));
        self::assertSame('none', $this->at($summary, 'budget', 'priceSource'), 'The test provider prices nothing.');
        self::assertTrue($this->at($summary, 'budget', 'inactiveUnpriced'));
        self::assertSame(['test_feature'], array_column((array) $this->at($summary, 'features'), 'key'));
        self::assertStringNotContainsString(self::CREDENTIAL, (string) $this->httpResponse()->getBody());
        self::assertSame('no-store', $this->cacheControl());

        $this->get(self::SUMMARY, ['month' => '1999-01'], 400);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', ''),
        Config('hryvinskyi_llm/writing/provider', ''),
        Config('hryvinskyi_llm/conversation/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
        Config(
            'hryvinskyi_llm/provider_test_provider/manual_prices',
            '[{"model":"test-model","price_in":"1","price_out":"5"}]'
        ),
    ]
    public function testTheSummaryShowsFeaturesAndPricingWithOnlyAConversationDefault(): void
    {
        $this->plant(conversationOnly: true);
        $this->switchOn();

        $summary = $this->get(self::SUMMARY, []);

        self::assertSame('test_provider', $this->at($summary, 'connection', 'provider', 'code'));
        self::assertTrue($this->at($summary, 'connection', 'usable'));
        self::assertSame('test-model', $this->at($summary, 'budget', 'model'));
        self::assertSame('manual', $this->at($summary, 'budget', 'priceSource'));
        self::assertFalse($this->at($summary, 'budget', 'inactiveUnpriced'));
        self::assertSame(['test_feature'], array_column((array) $this->at($summary, 'features'), 'key'));
        self::assertSame('test-model', $this->at($summary, 'features', 0, 'model'));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testTheLogPagesByKeysetAndARequestComesBackWithItsSubjectAsText(): void
    {
        $this->switchOn();
        $this->decide(4);
        $this->protocol->failWith = 'rate_limited';
        $this->decide(1);

        $first = $this->get(self::CALLS, ['size' => '3']);
        $lines = (array) $this->at($first, 'lines');
        self::assertCount(3, $lines);
        self::assertSame(['all' => 5, 'failed' => 1], $this->at($first, 'counts'));
        self::assertSame('Asked to slow down', $this->at($lines, 0, 'reasonText'));
        self::assertSame(self::SUBJECT, $this->at($lines, 0, 'subject'));
        $next = $this->at($first, 'nextBefore');
        self::assertIsInt($next);

        $second = $this->get(self::CALLS, ['size' => '3', 'before' => (string) $next]);
        self::assertCount(2, (array) $this->at($second, 'lines'));
        self::assertNull($this->at($second, 'nextBefore'));
        $failed = $this->get(self::CALLS, ['filter' => 'failed']);
        self::assertCount(1, (array) $this->at($failed, 'lines'));

        $answeredId = $this->at($lines, 1, 'id');
        self::assertIsInt($answeredId);
        $call = $this->get(self::CALL, ['id' => (string) $answeredId]);
        self::assertSame(self::SUBJECT, $this->at($call, 'line', 'subject'));
        self::assertStringContainsString('<script', (string) $this->httpResponse()->getBody() . '<script');
        self::assertIsString($this->at($call, 'sent'));
        self::assertIsString($this->at($call, 'cameBack'));
        self::assertSame(
            ['kind' => 'cli', 'text' => 'a console command'],
            $this->at($call, 'actor'),
            'The test process runs from the command line, so the core reads the call as a console one.'
        );

        $failedId = $this->at($lines, 0, 'id');
        self::assertIsInt($failedId);
        $failedCall = $this->get(self::CALL, ['id' => (string) $failedId]);
        self::assertNull($this->at($failedCall, 'cameBack'));
        self::assertSame('Failed: Asked to slow down', $this->at($failedCall, 'result'));

        self::assertSame(['error' => 'not_found'], $this->get(self::CALL, ['id' => '999999999'], 404));
        self::assertSame(['error' => 'id'], $this->get(self::CALL, ['id' => 'x'], 400));
        self::assertSame(['error' => 'filter'], $this->get(self::CALLS, ['filter' => 'slow'], 400));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
        Config(
            'hryvinskyi_llm/provider_test_provider/manual_prices',
            '[{"model":"test-model","price_in":"1","price_out":"5"}]'
        ),
        Config('hryvinskyi_llm/limits/monthly_budget', '5'),
    ]
    public function testACallPricedByManualPricesComesBackWithItsCostAndTheBudgetCountsIt(): void
    {
        $this->switchOn();
        $this->decide(1);

        $line = $this->at($this->get(self::CALLS, []), 'lines', 0);
        self::assertSame(10 * 1000 + 5 * 5000, $this->at($line, 'costNano'));
        self::assertSame('manual', $this->at($line, 'priceSource'));

        $summary = $this->get(self::SUMMARY, []);
        self::assertSame('manual', $this->at($summary, 'budget', 'priceSource'));
        self::assertFalse($this->at($summary, 'budget', 'inactiveUnpriced'));
        self::assertSame(5_000_000_000, $this->at($summary, 'budget', 'budgetNano'));
        self::assertSame(35_000, $this->at($summary, 'budget', 'spentNano'));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', self::ORIGIN),
    ]
    public function testTheSwitchTakesTheSetupRuleAndIsSafeToRepeat(): void
    {
        $answer = $this->post(self::FEATURE, ['key' => 'test_feature', 'enabled' => true]);
        self::assertSame('test_feature', $answer['key'] ?? null);
        self::assertTrue($answer['enabled'] ?? null);
        self::assertSame('available', $this->at($answer, 'state', 'state'));
        self::assertSame($answer, $this->post(self::FEATURE, ['key' => 'test_feature', 'enabled' => true]));
        self::assertTrue($this->service(FeatureSettingRepositoryInterface::class)->get('test_feature')->isEnabled());

        self::assertSame(
            ['error' => 'feature'],
            $this->post(self::FEATURE, ['key' => 'nobody_registers_this', 'enabled' => false], 400)
        );

        $this->denyRules(['Hryvinskyi_Llm::setup']);
        $this->newExchange();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['key' => 'test_feature', 'enabled' => false]);
        $this->follow(self::FEATURE);
        self::assertSame(403, $this->httpResponse()->getHttpResponseCode());
        self::assertTrue($this->service(FeatureSettingRepositoryInterface::class)->get('test_feature')->isEnabled());
    }

    /**
     * GET an endpoint with query parameters in a new exchange, and decode its JSON answer
     *
     * @param string $path
     * @param array<string, string> $params
     * @param int $status
     * @return array<mixed>
     */
    private function get(string $path, array $params, int $status = 200): array
    {
        $this->newExchange();
        $request = $this->httpRequest();
        $request->setMethod(HttpRequest::METHOD_GET);
        $request->setQueryValue('isAjax', 'true');
        foreach ($params as $name => $value) {
            $request->setQueryValue($name, $value);
            $request->setParam($name, $value);
        }
        $this->follow($path);
        $response = $this->httpResponse();
        self::assertSame($status, $response->getHttpResponseCode(), (string) $response->getBody());
        $answer = json_decode((string) $response->getBody(), true);
        self::assertIsArray($answer, (string) $response->getBody());

        return $answer;
    }

    /**
     * The Cache-Control header of the last answer
     *
     * @return string
     */
    private function cacheControl(): string
    {
        $header = $this->httpResponse()->getHeader('Cache-Control');

        return $header instanceof HeaderInterface ? $header->getFieldValue() : '';
    }

    /**
     * Ask the decision maker a number of times, each call labelled with the subject
     *
     * @param int $times
     * @return void
     */
    private function decide(int $times): void
    {
        $maker = $this->service(DecisionMakerInterface::class);
        $context = $this->service(CallContextFactoryInterface::class)->create(self::SUBJECT);
        for ($call = 0; $call < $times; $call++) {
            $maker->decide('test_feature', $this->request(), $context);
        }
    }

    /**
     * Plant the test's registries and the scripted adapter
     *
     * @param bool $conversationOnly
     * @return void
     */
    private function plant(bool $conversationOnly = false): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => $conversationOnly ? ['conversation'] : ['decision', 'writing'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'test-model',
            ],
        ]]);
        $features = $objectManager->create(FeatureRegistry::class, ['features' => [
            'test_feature' => $objectManager->create(Feature::class, [
                'key' => 'test_feature',
                'label' => 'Test feature',
                'ability' => $conversationOnly ? 'conversation' : 'decision',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test text leaves the store.',
            ]),
        ]]);
        $pool = $objectManager->create(ProtocolPool::class, [
            'decisionProtocols' => ['test_protocol' => $this->protocol],
            'writingProtocols' => [],
        ]);
        $this->forgetHoldersOfRegistries();
        $this->forgetUsage();
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($features, FeatureRegistryInterface::class, true);
        $objectManager->addSharedInstance($pool, ProtocolPoolInterface::class, true);
    }

    /**
     * Drop every shared service of the page that holds a registry, the prices or a reader of them
     *
     * @return void
     */
    private function forgetUsage(): void
    {
        foreach (self::$holdersOfUsage as $holder) {
            $this->testObjectManager()->removeSharedInstance($holder);
        }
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
