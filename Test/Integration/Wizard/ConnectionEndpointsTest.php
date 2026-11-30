<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelListingInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Connection\ConnectionTester;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Model\Connection\ModelLister;
use Hryvinskyi\Llm\Model\Connection\Prober;
use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpTransport;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The wizard's connection endpoints through the real admin, container and database, with test providers declared
 * the way another module declares them and a scripted transport in place of the network
 *
 * The test endpoint runs the typed key against the typed endpoint and answers the listed models and the reason
 * codes, never the key. The save endpoint writes the key beside its endpoint in one save, so the key's save rule binds
 * it to that endpoint's origin and the provider can be called; saving the same body twice leaves the same rows. The
 * parent class adds the access tests of the test endpoint.
 *
 * The test provider's settings group is added to the configuration page's structure for the test, as a provider
 * module's own page declaration adds it.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class ConnectionEndpointsTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;
    use DeclaresTheCustomProvidersGroup;

    private const TEST = 'backend/hryvinskyi_llm/wizard/test';
    private const SAVE = 'backend/hryvinskyi_llm/wizard/saveConnection';
    private const KEY = 'sk-test-wizard-endpoint-91fa';
    private const GROUP = 'hryvinskyi_llm/provider_test_custom/';

    /**
     * Shared services this test replaces or that hold one it replaces
     *
     * @var list<class-string>
     */
    private const PLANTED = [
        ListingPool::class,
        ModelLister::class,
        Prober::class,
        ConnectionTester::class,
        Structure::class,
    ];

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::setup';

    /**
     * @var string
     */
    protected $uri = self::TEST;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * The scripted transport the tester sends through
     *
     * @var HttpTransport
     */
    private HttpTransport $transport;

    /**
     * Declare the test providers once the admin is signed in, and ask as the browser does: the parent's access
     * tests ask about a provider no module declares, which is answered without sending anything
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->declareTestProviders();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['provider' => 'gone_provider']);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $objectManager = $this->testObjectManager();
        $objectManager->removeSharedInstance(HttpTransportInterface::class, true);
        foreach (self::PLANTED as $planted) {
            $objectManager->removeSharedInstance($planted);
        }
        $this->forgetTestProviders();
        parent::tearDown();
    }

    public function testATestRunsTheTypedKeyAgainstTheTypedEndpointAndAnswersWithoutIt(): void
    {
        $this->plantTransport();

        $answer = $this->post(self::TEST, [
            'provider' => 'test_custom',
            'endpoint' => 'https://models.test.example/v1',
            'credential' => self::KEY,
        ]);

        self::assertSame('ok', $answer['reason'] ?? null);
        self::assertTrue($answer['successful'] ?? null);
        self::assertSame(['model-a', 'model-b'], $answer['models'] ?? null);
        self::assertSame('https://models.test.example', $answer['origin'] ?? null);
        self::assertSame('https://models.test.example · 2 models', $answer['line'] ?? null);
        self::assertCount(1, $this->transport->sent);
        self::assertSame(self::KEY, $this->transport->sent[0]->getConnection()->getCredential());
        self::assertStringNotContainsString(self::KEY, (string) $this->httpResponse()->getBody());
        self::assertStringNotContainsString('endpoint-91fa', (string) $this->httpResponse()->getBody());
    }

    public function testATestOfAProviderNoModuleDeclaresIsAnsweredNotRun(): void
    {
        $this->plantTransport();

        $answer = $this->post(self::TEST, ['provider' => 'gone_provider', 'credential' => self::KEY]);

        self::assertSame('unknown_provider', $answer['reason'] ?? null);
        self::assertSame([], $this->transport->sent);
        self::assertSame(['error' => 'provider'], $this->post(self::TEST, ['provider' => 'Not A Code'], 400));
    }

    public function testASavedKeyIsBoundToTheEndpointSavedWithItAndSavingTwiceLeavesTheSameRows(): void
    {
        $this->declareTheCustomProvidersGroup();
        $body = [
            'provider' => 'test_custom',
            'endpoint' => 'https://models.test.example/v1/',
            'credential' => self::KEY,
            'model' => 'custom-model',
        ];

        $slice = $this->post(self::SAVE, $body);
        $rows = $this->rows();

        $status = $this->service(ProviderStatusInterface::class)->of('test_custom');
        self::assertTrue($status->isUsable(), (string) $status->getRefusal()?->value);
        self::assertTrue($status->isCredentialSet());
        self::assertSame('https://models.test.example', $status->getBoundOrigin());
        self::assertSame('https://models.test.example/v1', $rows[self::GROUP . 'endpoint'] ?? null);
        self::assertSame('custom-model', $rows[self::GROUP . 'model'] ?? null);
        self::assertSame('test_custom', $rows['hryvinskyi_llm/writing/provider'] ?? null);
        self::assertSame('test_custom', $rows['hryvinskyi_llm/decision/provider'] ?? null);
        self::assertSame('1', $rows['hryvinskyi_llm/general/enabled'] ?? null);
        self::assertArrayHasKey(self::GROUP . 'credential', $rows);
        self::assertNotSame(self::KEY, $rows[self::GROUP . 'credential']);
        self::assertSame(['code' => 'test_custom', 'label' => 'Test custom endpoint'], $this->at(
            $slice,
            'current',
            'provider'
        ));
        self::assertStringNotContainsString(self::KEY, (string) json_encode($slice));

        $this->post(self::SAVE, $body);
        $again = $this->rows();

        self::assertSame(array_keys($rows), array_keys($again));
        unset($rows[self::GROUP . 'credential'], $again[self::GROUP . 'credential']);
        self::assertSame($rows, $again);
        self::assertSame(
            'https://models.test.example',
            $this->service(ProviderStatusInterface::class)->of('test_custom')->getBoundOrigin()
        );
    }

    public function testARefusedSaveAnswers400AndWritesNothing(): void
    {
        $this->declareTheCustomProvidersGroup();
        $before = $this->rows();

        self::assertSame(
            ['error' => 'endpoint_required'],
            $this->post(self::SAVE, ['provider' => 'test_custom', 'credential' => self::KEY], 400)
        );
        self::assertSame(
            ['error' => 'not_writing_provider'],
            $this->post(self::SAVE, ['provider' => 'test_decider'], 400)
        );
        self::assertSame($before, $this->rows());
    }

    /**
     * Plant the scripted transport and a listing for the test protocol that reads two models
     *
     * @return void
     */
    private function plantTransport(): void
    {
        $exchange = $this->service(HttpExchangeFactoryInterface::class)->delivered(200, '{}', [], 1, 'HTTP 200');
        $this->transport = new HttpTransport($exchange);
        $objectManager = $this->testObjectManager();
        foreach (self::PLANTED as $planted) {
            $objectManager->removeSharedInstance($planted);
        }
        $objectManager->addSharedInstance($this->transport, HttpTransportInterface::class, true);
        $objectManager->addSharedInstance(
            $objectManager->create(ListingPool::class, ['listings' => ['test_protocol' => $this->listing()]]),
            ListingPool::class
        );
    }

    /**
     * A listing that asks for `/models` with the key and reads one page of two model names
     *
     * @return ModelListingInterface
     */
    private function listing(): ModelListingInterface
    {
        $requests = $this->service(HttpRequestFactoryInterface::class);
        $pages = $this->service(ModelPageFactoryInterface::class);

        return new class ($requests, $pages) implements ModelListingInterface {
            public function __construct(
                private readonly HttpRequestFactoryInterface $requests,
                private readonly ModelPageFactoryInterface $pages
            ) {
            }

            public function request(ConnectionInterface $connection, string $cursor): HttpRequestInterface
            {
                return $this->requests->create(
                    $connection,
                    HttpMethod::Get,
                    '/models',
                    ['Authorization' => 'Bearer ' . $connection->getCredential()]
                );
            }

            public function read(HttpExchangeInterface $exchange): ModelPageInterface
            {
                return $this->pages->create(['model-a', 'model-b']);
            }
        };
    }
}
