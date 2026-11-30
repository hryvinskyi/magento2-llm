<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\TextWriterInterface;
use Hryvinskyi\Llm\Model\Config\Backend\ManualPrices;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Money\CallSpending;
use Hryvinskyi\Llm\Model\Money\MonthlyBudgetInterface;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The monthly money budget end to end, through the text writer, a recording adapter and the real tables.
 *
 * Two writing providers on the protocol `test_protocol`: `test_priced` declares a catalogue price for its model
 * `priced-model`, and `test_compatible` declares none, so its model `compatible-model` is priced only by manual
 * prices saved for it. Both are priced at 100 US dollars per million input tokens and 400 per million output tokens
 * (100 000 and 400 000 billionths of a dollar per token). The request sends 22 bytes (counted as 8 tokens) with an
 * output cap of 100 tokens, so it reserves 8 × 100 000 + 100 × 400 000 = 40 800 000 billionths: a budget of 0.04
 * dollars does not hold it, one of 5 does. The adapter answers with 10 input and 5 output tokens, so an answered
 * call costs 10 × 100 000 + 5 × 400 000 = 3 000 000 billionths.
 *
 * Every row is written inside the test's transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class MonthlyBudgetFlowTest extends TestCase
{
    use DeclaresTestProviders;

    private const FEATURE = 'test_money_write';
    private const CREDENTIAL = 'sk-test-credential-m0n3y';
    private const PRICED_ORIGIN = 'https://priced.test.example';
    private const COMPATIBLE_ORIGIN = 'https://compatible.test.example';
    private const MANUAL_PRICES = 'hryvinskyi_llm/provider_test_compatible/manual_prices';
    private const CALL_COST = 3000000;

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
        CallSpending::class,
    ];

    /**
     * @var RecordingWritingProtocol
     */
    private RecordingWritingProtocol $protocol;

    /**
     * @var list<string>
     */
    private array $invalidatedBefore = [];

    protected function setUp(): void
    {
        $this->invalidatedBefore = array_keys($this->service(TypeListInterface::class)->getInvalidated());
        $this->protocol = $this->newInstance(RecordingWritingProtocol::class);
        $this->plant();
    }

    protected function tearDown(): void
    {
        $this->testObjectManager()->removeSharedInstance(ProtocolPoolInterface::class, true);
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

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_priced'),
        Config('hryvinskyi_llm/provider_test_priced/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_priced/credential_origin', self::PRICED_ORIGIN),
        Config('hryvinskyi_llm/limits/monthly_budget', '5'),
    ]
    public function testAnAnsweredCallIsJournalledWithItsCostAndRaisesTheMonthsSpendByIt(): void
    {
        $this->switchOn();
        $spentBefore = $this->service(MonthlyBudgetInterface::class)->spentThisMonth();

        $result = $this->write();

        self::assertSame(Outcome::Answered, $result->getOutcome());
        $line = $this->onlyLine();
        self::assertSame((string) self::CALL_COST, self::scalar($line['cost_nano']));
        self::assertSame('0', self::scalar($line['cost_estimated']));
        self::assertSame('catalogue', self::scalar($line['cost_source']));
        self::assertSame(
            $spentBefore + self::CALL_COST,
            $this->service(MonthlyBudgetInterface::class)->spentThisMonth()
        );
        self::assertSame(0, $this->service(MonthlyBudgetInterface::class)->reservedThisMonth());
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_priced'),
        Config('hryvinskyi_llm/provider_test_priced/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_priced/credential_origin', self::PRICED_ORIGIN),
        Config('hryvinskyi_llm/limits/monthly_budget', '0.04'),
    ]
    public function testABudgetJustBelowTheReservationStopsTheCallBeforeAnythingIsSent(): void
    {
        $this->switchOn();

        $result = $this->write();

        self::assertSame(Outcome::OverBudget, $result->getOutcome());
        self::assertSame(CoreReasonInterface::MONTHLY_BUDGET, $result->getReason());
        self::assertSame(0, $this->protocol->calls);
        self::assertSame([], $this->lines());
        self::assertSame(0, $this->service(MonthlyBudgetInterface::class)->reservedThisMonth());
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_compatible'),
        Config('hryvinskyi_llm/provider_test_compatible/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_compatible/credential_origin', self::COMPATIBLE_ORIGIN),
        Config('hryvinskyi_llm/provider_test_compatible/model', 'compatible-model'),
        Config('hryvinskyi_llm/limits/monthly_budget', '5'),
    ]
    public function testAManuallyPricedCallIsJournalledWithItsCostAtTheEnteredPrices(): void
    {
        $this->switchOn();
        $this->saveManualPrices(['_1' => ['model' => 'compatible-model', 'price_in' => '100', 'price_out' => '400']]);

        $result = $this->write();

        self::assertSame(Outcome::Answered, $result->getOutcome());
        $line = $this->onlyLine();
        self::assertSame((string) self::CALL_COST, self::scalar($line['cost_nano']));
        self::assertSame('manual', self::scalar($line['cost_source']));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_compatible'),
        Config('hryvinskyi_llm/provider_test_compatible/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_compatible/credential_origin', self::COMPATIBLE_ORIGIN),
        Config('hryvinskyi_llm/provider_test_compatible/model', 'compatible-model'),
        Config('hryvinskyi_llm/limits/monthly_budget', '0.04'),
    ]
    public function testTheBudgetStopsAManuallyPricedCallAndLetsItThroughOnceThePricesAreRemoved(): void
    {
        $this->switchOn();
        $this->saveManualPrices(['_1' => ['model' => 'compatible-model', 'price_in' => '100', 'price_out' => '400']]);

        $stopped = $this->write();

        self::assertSame(Outcome::OverBudget, $stopped->getOutcome());
        self::assertSame(CoreReasonInterface::MONTHLY_BUDGET, $stopped->getReason());
        self::assertSame(0, $this->protocol->calls);

        $this->saveManualPrices(['__empty' => '']);
        $unpriced = $this->write();

        self::assertSame(Outcome::Answered, $unpriced->getOutcome());
        self::assertSame(1, $this->protocol->calls);
        $line = $this->onlyLine();
        self::assertNull($line['cost_nano']);
        self::assertNull($line['cost_source']);
    }

    /**
     * Write the test's request through the text writer
     *
     * @return WritingResultInterface
     */
    private function write(): WritingResultInterface
    {
        return $this->service(TextWriterInterface::class)->write(
            self::FEATURE,
            $this->service(WritingRequestFactoryInterface::class)->create('Summarise.', 'Late parcel.', null, 100)
        );
    }

    /**
     * Switch the test feature on, served by the ability's default provider
     *
     * @return void
     */
    private function switchOn(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create(self::FEATURE, true)
        );
    }

    /**
     * Save the compatible provider's manual prices through their backend model, and read them from now on
     *
     * The value the backend model stored is put into the configuration in memory, beside the test's fixture values.
     * Reloading the configuration from the database instead would drop those fixture values (the module switch,
     * the provider, the credential), and the feature would read as off.
     *
     * @param array<string, mixed> $rows
     * @return void
     */
    private function saveManualPrices(array $rows): void
    {
        $model = $this->newInstance(ManualPrices::class);
        $model->addData(['path' => self::MANUAL_PRICES, 'value' => $rows, 'scope' => 'default', 'scope_id' => 0]);
        $model->save();
        $this->service(MutableScopeConfigInterface::class)->setValue(
            self::MANUAL_PRICES,
            $model->getData('value')
        );
        $this->forgetPrices();
        $this->forgetHoldersOfRegistries();
    }

    /**
     * Plant the two test providers, the test feature and the recording adapter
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
                'default_endpoint' => self::PRICED_ORIGIN,
                'default_model' => 'priced-model',
                'models' => [
                    'priced-model' => ['price_in' => '100', 'price_out' => '400'],
                ],
                'prices_as_of' => '2026-11-14',
            ],
            'test_compatible' => [
                'label' => 'Test compatible endpoint',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => self::COMPATIBLE_ORIGIN,
            ],
        ]]);
        $features = $objectManager->create(FeatureRegistry::class, ['features' => [
            self::FEATURE => $objectManager->create(Feature::class, [
                'key' => self::FEATURE,
                'label' => 'Test money write',
                'ability' => 'writing',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test text leaves the store.',
            ]),
        ]]);
        $pool = $objectManager->create(ProtocolPool::class, [
            'decisionProtocols' => [],
            'writingProtocols' => ['test_protocol' => $this->protocol],
        ]);
        $this->forgetHoldersOfRegistries();
        $this->forgetPrices();
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($features, FeatureRegistryInterface::class, true);
        $objectManager->addSharedInstance($pool, ProtocolPoolInterface::class, true);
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

    /**
     * Every journal line of the test feature
     *
     * @return list<array<mixed>>
     */
    private function lines(): array
    {
        $connection = $this->connection();
        $rows = [];
        $select = $connection->select()
            ->from($this->service(CallResource::class)->getMainTable())
            ->where(CallResource::FEATURE_KEY . ' = ?', self::FEATURE);
        foreach ($connection->fetchAll($select) as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * The one journal line of the test feature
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
}
