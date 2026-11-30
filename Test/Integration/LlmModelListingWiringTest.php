<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ModelInfoFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderPresentationFactoryInterface;
use Hryvinskyi\Llm\Api\ModelCatalogueInterface;
use Hryvinskyi\Llm\Api\ProviderPresentationsInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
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
use Hryvinskyi\Llm\Model\Connection\ConnectionTester;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Model\Connection\ModelLister;
use Hryvinskyi\Llm\Model\Connection\Prober;
use Hryvinskyi\Llm\Model\Connection\TestWording;
use Hryvinskyi\Llm\Model\Data\Factory\ModelInfoFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ModelPageFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ModelPriceFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ProviderPresentationFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\ModelInfo;
use Hryvinskyi\Llm\Model\Data\ModelPage;
use Hryvinskyi\Llm\Model\Data\ModelPrice;
use Hryvinskyi\Llm\Model\Data\ProviderPresentation;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\ProviderPresentations;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpTransport;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The model listing, the provider presentations and the model catalogue resolve through the real container: each
 * port to its implementation, the generated factories build real values, a provider's presentation and catalogue
 * declared as `di.xml` data are read back, no protocol lists until a protocol module adds a listing, and the
 * tester runs a listing that is added
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class LlmModelListingWiringTest extends TestCase
{
    use DeclaresTestProviders;

    private const TYPED_KEY = 'sk-test-typed-credential-4e1b';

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
    ];

    protected function setUp(): void
    {
        $this->declareTestProviders();
    }

    protected function tearDown(): void
    {
        $objectManager = $this->testObjectManager();
        $objectManager->removeSharedInstance(HttpTransportInterface::class, true);
        foreach (self::PLANTED as $planted) {
            $objectManager->removeSharedInstance($planted);
        }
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

    public function testTheFactoriesBuildRealValues(): void
    {
        $page = $this->service(ModelPageFactoryInterface::class)->create(['model-a', 7], 'next');
        $unreadable = $this->service(ModelPageFactoryInterface::class)->unreadable();
        $presentation = $this->service(ProviderPresentationFactoryInterface::class)
            ->create('Writes texts.', 'auto_awesome', 'sk-...', 'Create a key in the console.', 10);
        $price = $this->service(ModelPriceFactoryInterface::class)->create(1250, 5000);
        $priced = $this->service(ModelInfoFactoryInterface::class)
            ->create('model-a', ['model-a-1'], 'Fast.', 1000, true, $price);
        $unpriced = $this->service(ModelInfoFactoryInterface::class)->create('model-b');

        self::assertInstanceOf(ModelPage::class, $page);
        self::assertSame(['model-a'], $page->getModels());
        self::assertSame('next', $page->getNextCursor());
        self::assertFalse($unreadable->isReadable());
        self::assertInstanceOf(ProviderPresentation::class, $presentation);
        self::assertSame('auto_awesome', $presentation->getIcon());
        self::assertSame(10, $presentation->getSortOrder());
        self::assertInstanceOf(ModelPrice::class, $price);
        self::assertInstanceOf(ModelInfo::class, $priced);
        self::assertSame($price, $priced->getPrice());
        self::assertSame(['model-a-1'], $priced->getAliases());
        self::assertNull($unpriced->getPrice());
    }

    public function testAProvidersPresentationAndCatalogueAreReadBackThroughThePorts(): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_presented' => [
                'label' => 'Test presented',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://api.example.com',
                'presentation' => [
                    'description' => 'Writes texts.',
                    'icon' => 'auto_awesome',
                    'key_hint' => 'sk-...',
                    'console_hint' => 'Create a key in the console.',
                    'sort_order' => '10',
                ],
                'models' => [
                    'model-small' => [
                        'description' => 'Fast and cheap.',
                        'context_tokens' => '200000',
                        'price_in' => '1.25',
                        'price_out' => '5',
                        'recommended' => true,
                        'aliases' => ['snapshot' => 'model-small-20260101'],
                    ],
                    'model-large' => ['description' => 'Careful.'],
                ],
                'prices_as_of' => '2026-11-14',
            ],
        ]]);
        $this->forgetHoldersOfRegistries();
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);

        $presentation = $this->service(ProviderPresentationsInterface::class)->of('test_presented');
        $catalogue = $this->service(ModelCatalogueInterface::class);
        $small = $catalogue->find('test_presented', 'model-small-20260101');

        self::assertSame('Writes texts.', $presentation->getDescription());
        self::assertSame('auto_awesome', $presentation->getIcon());
        self::assertSame('sk-...', $presentation->getKeyHint());
        self::assertSame(10, $presentation->getSortOrder());
        self::assertSame('cloud', $this->service(ProviderPresentationsInterface::class)->of('gone')->getIcon());
        self::assertSame(['model-small', 'model-large'], array_keys($catalogue->forProvider('test_presented')));
        self::assertNotNull($small);
        self::assertSame('model-small', $small->getId());
        self::assertSame(200000, $small->getContextTokens());
        self::assertTrue($small->isRecommended());
        self::assertSame(1250, $small->getPrice()?->getInputNanoPerToken());
        self::assertNull($catalogue->find('test_presented', 'model-large')?->getPrice());
        self::assertNull($catalogue->find('test_presented', 'model-sm'));
        self::assertSame('2026-11-14', $catalogue->pricesAsOf('test_presented'));
    }

    public function testNoProtocolListsUntilAProtocolModuleAddsAListing(): void
    {
        self::assertNull($this->service(ListingPool::class)->get('test_protocol'));
    }

    public function testTheTesterListsTheModelsThroughAListingThatIsAdded(): void
    {
        $exchange = $this->service(HttpExchangeFactoryInterface::class)->delivered(200, '{}', [], 1, 'HTTP 200');
        $transport = new HttpTransport($exchange);
        $this->plant($transport, $this->listing());

        $result = $this->service(ConnectionTesterInterface::class)
            ->test('test_custom', 'https://models.test.example/v1', self::TYPED_KEY);
        $wording = $this->service(TestWording::class);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertTrue($result->isListed());
        self::assertSame(['model-a', 'model-b'], $result->getModels());
        self::assertSame('https://models.test.example', $result->getOrigin());
        self::assertCount(1, $transport->sent);
        self::assertSame('', $transport->sent[0]->getConnection()->getModel());
        self::assertSame(ConnectionTester::TOTAL_SECONDS, $transport->sent[0]->getTotalSeconds());
        self::assertSame('https://models.test.example · 2 models', $wording->lineFor($result)->render());
    }

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function ports(): array
    {
        return [
            'provider presentations' => [ProviderPresentationsInterface::class, ProviderPresentations::class],
            'model catalogue' => [ModelCatalogueInterface::class, ModelCatalogue::class],
            'model page factory' => [ModelPageFactoryInterface::class, ModelPageFactoryAdapter::class],
            'presentation factory' => [
                ProviderPresentationFactoryInterface::class,
                ProviderPresentationFactoryAdapter::class,
            ],
            'model info factory' => [ModelInfoFactoryInterface::class, ModelInfoFactoryAdapter::class],
            'model price factory' => [ModelPriceFactoryInterface::class, ModelPriceFactoryAdapter::class],
            'model lister' => [ModelLister::class, ModelLister::class],
            'connection tester' => [ConnectionTesterInterface::class, ConnectionTester::class],
            'test wording' => [TestWording::class, TestWording::class],
        ];
    }

    /**
     * Plant a transport and a listing pool holding a listing for the test protocol
     *
     * @param HttpTransportInterface $transport
     * @param ModelListingInterface $listing
     * @return void
     */
    private function plant(HttpTransportInterface $transport, ModelListingInterface $listing): void
    {
        $objectManager = $this->testObjectManager();
        foreach (self::PLANTED as $planted) {
            $objectManager->removeSharedInstance($planted);
        }
        $objectManager->addSharedInstance($transport, HttpTransportInterface::class, true);
        $objectManager->addSharedInstance(
            $objectManager->create(ListingPool::class, ['listings' => ['test_protocol' => $listing]]),
            ListingPool::class
        );
    }

    /**
     * A listing that asks for `/models` and reads one page of two model names and a name it must drop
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
                return $this->pages->create(['model-a', '<b>dropped</b>', 'model-b']);
            }
        };
    }
}
