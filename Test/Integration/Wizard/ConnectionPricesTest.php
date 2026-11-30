<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\ModelPricesInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Wizard\CatalogueSlice;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSaver;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSlice;
use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Manual prices sent with the wizard's connection save: stored in the same write as the connection, and answered by
 * the model prices port as entered by hand; a price for a model the provider's price list prices, or a price that is
 * not one, refuses the save and nothing of the connection is stored
 *
 * The custom test provider is declared with a price list of one model, `listed-model`, so a model typed beside it is
 * one the price list does not price. Its settings group, with the manual prices field and its save rule, is added to
 * the configuration page's structure for the test.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class ConnectionPricesTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;
    use DeclaresTheCustomProvidersGroup;

    private const SAVE = 'backend/hryvinskyi_llm/wizard/saveConnection';
    private const KEY = 'sk-test-wizard-prices-4b1e';
    private const GROUP = 'hryvinskyi_llm/provider_test_custom/';

    /**
     * Shared services that hold the price list, the manual prices or the configuration page's structure
     *
     * @var list<class-string>
     */
    private const HOLDERS = [
        ModelCatalogue::class,
        ManualPriceRules::class,
        ManualPriceRows::class,
        ModelPrices::class,
        CatalogueSlice::class,
        ConnectionSlice::class,
        ConnectionSaver::class,
        Structure::class,
    ];

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::setup';

    /**
     * @var string
     */
    protected $uri = self::SAVE;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * Declare the priced custom provider and its settings group once the admin is signed in; the parent's access
     * tests ask about a provider no module declares, which is answered without writing anything
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->declareTestProviders();
        $this->declareThePricedCustomProvider();
        $this->declareTheCustomProvidersGroup();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['provider' => 'gone_provider']);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->forgetHolders();
        $this->forgetTestProviders();
        $this->service(ReinitableConfigInterface::class)->reinit();
        parent::tearDown();
    }

    public function testPricesOfATypedModelAreStoredWithTheConnectionAndAnsweredAsEnteredByHand(): void
    {
        $slice = $this->post(
            self::SAVE,
            $this->connection('own-model', ['own-model' => ['in' => '1.25', 'out' => '5']])
        );

        $rows = $this->rows();
        self::assertSame('own-model', $rows[self::GROUP . 'model'] ?? null);
        self::assertSame('https://models.test.example/v1', $rows[self::GROUP . 'endpoint'] ?? null);
        self::assertArrayHasKey(self::GROUP . 'manual_prices', $rows);
        $catalogue = $this->catalogueOf($slice, 'test_custom');
        self::assertSame(
            [['model' => 'own-model', 'in' => '1.25', 'out' => '5', 'inNano' => 1250, 'outNano' => 5000]],
            $catalogue['manualPrices'] ?? null
        );

        $this->service(ReinitableConfigInterface::class)->reinit();
        $this->forgetHolders();
        $quote = $this->service(ModelPricesInterface::class)->priceOf('test_custom', 'own-model');

        self::assertNotNull($quote);
        self::assertSame(PriceSource::Manual, $quote->getSource());
        self::assertSame(1250, $quote->getPrice()->getInputNanoPerToken());
        self::assertSame(5000, $quote->getPrice()->getOutputNanoPerToken());
    }

    public function testPricesSentAgainReplaceTheModelsRowAndTwoEmptyPricesRemoveIt(): void
    {
        $this->post(self::SAVE, $this->connection('own-model', ['own-model' => ['in' => '1', 'out' => '5']]));
        $this->service(ReinitableConfigInterface::class)->reinit();
        $this->forgetHolders();

        $replaced = $this->post(self::SAVE, ['provider' => 'test_custom', 'prices' => [
            'own-model' => ['in' => '2', 'out' => '8'],
        ]]);

        self::assertSame(
            [['model' => 'own-model', 'in' => '2', 'out' => '8', 'inNano' => 2000, 'outNano' => 8000]],
            $this->catalogueOf($replaced, 'test_custom')['manualPrices'] ?? null
        );

        $this->service(ReinitableConfigInterface::class)->reinit();
        $this->forgetHolders();
        $removed = $this->post(self::SAVE, ['provider' => 'test_custom', 'prices' => [
            'own-model' => ['in' => '', 'out' => ''],
        ]]);

        self::assertSame([], $this->catalogueOf($removed, 'test_custom')['manualPrices'] ?? null);
    }

    /**
     * @param string $model the default model sent
     * @param array<string, array{in: string, out: string}> $prices
     * @param string $reason
     * @return void
     */
    #[DataProvider('refusedPrices')]
    public function testARefusedPriceRefusesTheSaveAndStoresNothingOfTheConnection(
        string $model,
        array $prices,
        string $reason
    ): void {
        $before = $this->rows();

        self::assertSame(['error' => $reason], $this->post(self::SAVE, $this->connection($model, $prices), 400));

        self::assertSame($before, $this->rows());
    }

    /**
     * Prices the save refuses, with the reason it answers
     *
     * @return array<string, array{string, array<string, array{in: string, out: string}>, string}>
     */
    public static function refusedPrices(): array
    {
        return [
            'a model the price list prices' => [
                'listed-model',
                ['listed-model' => ['in' => '9', 'out' => '9']],
                'invalid_prices',
            ],
            'a decimal comma' => ['own-model', ['own-model' => ['in' => '1,5', 'out' => '5']], 'invalid_prices'],
            'a negative price' => ['own-model', ['own-model' => ['in' => '-1', 'out' => '5']], 'invalid_prices'],
            'one of the two prices only' => [
                'own-model',
                ['own-model' => ['in' => '1', 'out' => '']],
                'invalid_prices',
            ],
            'above 10 000 dollars per million' => [
                'own-model',
                ['own-model' => ['in' => '10000.001', 'out' => '5']],
                'invalid_prices',
            ],
            'a model that is not chosen' => [
                'own-model',
                ['other-model' => ['in' => '1', 'out' => '5']],
                'invalid_prices',
            ],
        ];
    }

    /**
     * A connection save of the custom test provider with a key, an endpoint and a default model
     *
     * @param string $model
     * @param array<string, array{in: string, out: string}> $prices
     * @return array<string, mixed>
     */
    private function connection(string $model, array $prices): array
    {
        return [
            'provider' => 'test_custom',
            'endpoint' => 'https://models.test.example/v1',
            'credential' => self::KEY,
            'model' => $model,
            'prices' => $prices,
        ];
    }

    /**
     * The price list a connection slice carries for a provider
     *
     * @param array<mixed> $slice
     * @param string $provider
     * @return array<mixed>
     */
    private function catalogueOf(array $slice, string $provider): array
    {
        $catalogues = $slice['catalogues'] ?? null;
        self::assertIsArray($catalogues);
        foreach ($catalogues as $catalogue) {
            if (is_array($catalogue) && ($catalogue['provider'] ?? null) === $provider) {
                return $catalogue;
            }
        }
        self::fail(sprintf('The slice carries no price list of "%s".', $provider));
    }

    /**
     * Declare the custom test provider again, with a price list of one model, beside the other test providers
     *
     * @return void
     */
    private function declareThePricedCustomProvider(): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://llm.test.example',
                'default_model' => 'test-model',
            ],
            'test_custom' => [
                'label' => 'Test custom endpoint',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'requires_endpoint' => true,
                'models' => [
                    'listed-model' => ['price_in' => '0.5', 'price_out' => '2'],
                ],
                'prices_as_of' => '2026-11-14',
            ],
        ]]);
        $this->forgetHoldersOfRegistries();
        $this->forgetHolders();
        $objectManager->removeSharedInstance(ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
    }

    /**
     * Drop the shared services that hold the price list, the manual prices or the page's structure
     *
     * @return void
     */
    private function forgetHolders(): void
    {
        foreach (self::HOLDERS as $holder) {
            $this->testObjectManager()->removeSharedInstance($holder);
        }
    }
}
