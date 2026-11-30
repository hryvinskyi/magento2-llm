<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\ModelPricesInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Config\Backend\ManualPrices;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * Manual prices saved through their backend model, the way the platform saves a configuration value, and read back
 * through the model prices port.
 *
 * The test declares the provider `test_priced` (writing) with a catalogue of one priced model, `test-listed`, by
 * planting the provider registry in the object manager, and takes it out again.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class ManualPricesTest extends TestCase
{
    use DeclaresTestProviders;

    private const PATH = 'hryvinskyi_llm/provider_test_priced/manual_prices';

    /**
     * Shared services that hold the catalogue or the manual price rows
     *
     * @var list<class-string>
     */
    private static array $holdersOfPrices = [
        ModelCatalogue::class,
        ManualPriceRules::class,
        ManualPriceRows::class,
        ModelPrices::class,
    ];

    /**
     * @var list<string>
     */
    private array $invalidatedBefore = [];

    protected function setUp(): void
    {
        $this->invalidatedBefore = array_keys($this->service(TypeListInterface::class)->getInvalidated());
        $this->plant();
    }

    protected function tearDown(): void
    {
        $this->forgetPrices();
        $this->forgetTestProviders();
        $cacheTypes = $this->service(TypeListInterface::class);
        foreach (array_keys($cacheTypes->getInvalidated()) as $type) {
            if (!in_array($type, $this->invalidatedBefore, true)) {
                $cacheTypes->cleanType($type);
            }
        }
        $this->service(ReinitableConfigInterface::class)->reinit();
    }

    public function testSavedManualPricesAreReadBackForAModelTheCatalogueDoesNotPrice(): void
    {
        $this->save([
            '_1' => ['model' => 'test-custom', 'price_in' => '1.25', 'price_out' => '5'],
            '_2' => ['model' => '', 'price_in' => '', 'price_out' => ''],
            '__empty' => '',
        ]);
        $this->service(ReinitableConfigInterface::class)->reinit();
        $this->forgetPrices();

        $quote = $this->service(ModelPricesInterface::class)->priceOf('test_priced', 'test-custom');

        self::assertNotNull($quote);
        self::assertSame(PriceSource::Manual, $quote->getSource());
        self::assertSame(1250, $quote->getPrice()->getInputNanoPerToken());
        self::assertSame(5000, $quote->getPrice()->getOutputNanoPerToken());
        self::assertSame(
            PriceSource::Catalogue,
            $this->service(ModelPricesInterface::class)->priceOf('test_priced', 'test-listed')?->getSource()
        );
    }

    public function testARowForAModelTheCataloguePricesIsRefusedAtSave(): void
    {
        try {
            $this->save(['_1' => ['model' => 'test-listed', 'price_in' => '9', 'price_out' => '9']]);
            self::fail('A manual price for a model the catalogue prices was saved.');
        } catch (LocalizedException $exception) {
            self::assertStringContainsString('test-listed', $exception->getMessage());
            self::assertStringContainsString('Row 1', $exception->getMessage());
        }
    }

    /**
     * Save rows through the backend model, as the platform saves a configuration value
     *
     * @param array<string, mixed> $rows
     * @return void
     */
    private function save(array $rows): void
    {
        $model = $this->newInstance(ManualPrices::class);
        $model->addData(['path' => self::PATH, 'value' => $rows, 'scope' => 'default', 'scope_id' => 0]);
        $model->save();
    }

    /**
     * Plant the test provider with its catalogue
     *
     * @return void
     */
    private function plant(): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_priced' => [
                'label' => 'Test priced provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://priced.test.example',
                'default_model' => 'test-listed',
                'models' => [
                    'test-listed' => ['price_in' => '0.5', 'price_out' => '2'],
                ],
                'prices_as_of' => '2026-11-14',
            ],
        ]]);
        $this->forgetHoldersOfRegistries();
        $this->forgetPrices();
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
    }

    /**
     * Drop every shared service that holds the catalogue or the manual price rows
     *
     * @return void
     */
    private function forgetPrices(): void
    {
        foreach (self::$holdersOfPrices as $holder) {
            $this->testObjectManager()->removeSharedInstance($holder);
        }
    }
}
