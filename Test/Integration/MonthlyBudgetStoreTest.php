<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Config\Backend\MonthlyBudget as MonthlyBudgetBackend;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\BudgetSettingsInterface;
use Hryvinskyi\Llm\Model\Money\Cost;
use Hryvinskyi\Llm\Model\Money\CostFactoryInterface;
use Hryvinskyi\Llm\Model\Money\MonthlyBudget;
use Hryvinskyi\Llm\Model\Money\MonthlyBudgetInterface;
use Hryvinskyi\Llm\Model\Money\SpendNoticeStoreInterface;
use Hryvinskyi\Llm\Model\Money\SpendRetentionInterface;
use Hryvinskyi\Llm\Model\Money\SpendStoreInterface;
use Hryvinskyi\Llm\Model\ResourceModel\Spend as SpendResource;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The monthly budget's tables, ports and settings through the real container and database.
 *
 * Every row is written inside the test's transaction and rolled back; the months used are long past, so no real
 * spend is touched.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class MonthlyBudgetStoreTest extends TestCase
{
    use DeclaresTestProviders;

    private const MONTH = '2001-03';

    /**
     * @var list<string>
     */
    private array $invalidatedBefore = [];

    protected function setUp(): void
    {
        $this->invalidatedBefore = array_keys($this->service(TypeListInterface::class)->getInvalidated());
    }

    protected function tearDown(): void
    {
        $cacheTypes = $this->service(TypeListInterface::class);
        foreach (array_keys($cacheTypes->getInvalidated()) as $type) {
            if (!in_array($type, $this->invalidatedBefore, true)) {
                $cacheTypes->cleanType($type);
            }
        }
        $this->service(ReinitableConfigInterface::class)->reinit();
    }

    public function testTheMoneyPortsResolveToTheirImplementations(): void
    {
        self::assertInstanceOf(MonthlyBudget::class, $this->service(MonthlyBudgetInterface::class));
        self::assertInstanceOf(SpendResource::class, $this->service(SpendStoreInterface::class));
        self::assertInstanceOf(SpendResource::class, $this->service(SpendNoticeStoreInterface::class));
        self::assertInstanceOf(SpendResource::class, $this->service(SpendRetentionInterface::class));
    }

    public function testTheGeneratedFactoryBuildsBothKindsOfCost(): void
    {
        $costs = $this->service(CostFactoryInterface::class);
        $priced = $costs->priced(31250000, PriceSource::Manual, true);
        $unpriced = $costs->unpriced();

        self::assertInstanceOf(Cost::class, $priced);
        self::assertSame(31250000, $priced->getNano());
        self::assertTrue($priced->isEstimated());
        self::assertSame(PriceSource::Manual, $priced->getSource());
        self::assertNull($unpriced->getNano());
        self::assertNull($unpriced->getSource());
    }

    public function testACleanInstallHasNoBudgetPausesAndWarnsAtEightyPercent(): void
    {
        $settings = $this->service(BudgetSettingsInterface::class);

        self::assertNull($settings->budgetNano());
        self::assertSame(AtLimitPolicy::Pause, $settings->atLimit());
        self::assertTrue($settings->warnsAt80());
    }

    public function testABudgetSavedThroughItsBackendModelIsReadBackInBillionthsOfADollar(): void
    {
        $this->saveBudget(' 12.50 ');
        $this->service(ReinitableConfigInterface::class)->reinit();

        self::assertSame(12500000000, $this->service(BudgetSettingsInterface::class)->budgetNano());
    }

    public function testABudgetThatIsNotAnAmountIsRefusedAtSave(): void
    {
        $this->expectException(LocalizedException::class);

        $this->saveBudget('12,50');
    }

    public function testSettlingReplacesTheReservationWithTheActualCost(): void
    {
        $store = $this->store();
        $reservation = $store->reserve(self::MONTH, 500, 1000, '2001-03-10 09:00:00', '2001-03-10 09:01:10');
        self::assertNotNull($reservation);

        self::assertSame(120, $store->settle($reservation, self::MONTH, 120));
        self::assertSame(0, $store->reserved(self::MONTH, '2001-03-10 09:00:00'));
        self::assertSame(120, $store->spent(self::MONTH));
    }

    public function testAnActualCostAboveTheReservationPassesTheBudgetAndRefusesTheNextReservation(): void
    {
        $store = $this->store();
        $reservation = $store->reserve(self::MONTH, 1000, 1000, '2001-03-10 09:00:00', '2001-03-10 09:01:10');

        self::assertSame(1100, $store->settle($reservation, self::MONTH, 1100));
        self::assertNull($store->reserve(self::MONTH, 0, 1000, '2001-03-10 09:00:00', '2001-03-10 09:01:10'));
    }

    public function testAnExpiredReservationIsNotCountedAndIsRemovedByThePurge(): void
    {
        $store = $this->store();
        self::assertNotNull($store->reserve(self::MONTH, 900, 1000, '2001-03-10 09:00:00', '2001-03-10 09:00:30'));

        self::assertSame(900, $store->reserved(self::MONTH, '2001-03-10 09:00:29'));
        self::assertSame(0, $store->reserved(self::MONTH, '2001-03-10 09:00:30'));
        self::assertNotNull(
            $store->reserve(self::MONTH, 1000, 1000, '2001-03-10 09:00:30', '2001-03-10 09:01:40'),
            'An expired reservation still held its money.'
        );
        self::assertSame(1, $store->deleteReservationsExpiredBy('2001-03-10 09:00:30', 100));
        self::assertSame(1000, $store->reserved(self::MONTH, '2001-03-10 09:00:30'));
    }

    public function testAReleasedReservationAddsNothing(): void
    {
        $store = $this->store();
        $reservation = $store->reserve(self::MONTH, 700, 1000, '2001-03-10 09:00:00', '2001-03-10 09:01:10');
        self::assertNotNull($reservation);

        $store->release($reservation);

        self::assertSame(0, $store->reserved(self::MONTH, '2001-03-10 09:00:00'));
        self::assertSame(0, $store->spent(self::MONTH));
    }

    public function testEachNoticeIsClaimedOnceAMonth(): void
    {
        $store = $this->store();

        self::assertTrue($store->claimWarning(self::MONTH, '2001-03-10 09:00:00'));
        self::assertFalse($store->claimWarning(self::MONTH, '2001-03-11 09:00:00'));
        self::assertTrue($store->claimReached(self::MONTH, '2001-03-12 09:00:00'));
        self::assertFalse($store->claimReached(self::MONTH, '2001-03-13 09:00:00'));
        self::assertTrue($store->claimWarning('2001-04', '2001-04-01 00:00:00'));
    }

    public function testMonthsBeforeAMonthAreDeletedAndTheMonthStays(): void
    {
        $store = $this->store();
        $store->settle(null, '2001-01', 10);
        $store->settle(null, '2001-02', 20);
        $store->settle(null, self::MONTH, 30);

        self::assertSame(2, $store->deleteMonthsBefore('2001-03', 100));
        self::assertSame(0, $store->spent('2001-01'));
        self::assertSame(30, $store->spent(self::MONTH));
    }

    /**
     * The tables of the monthly budget
     *
     * @return SpendResource
     */
    private function store(): SpendResource
    {
        return $this->service(SpendResource::class);
    }

    /**
     * Save the budget through its backend model, as the platform saves a configuration value
     *
     * @param string $dollars
     * @return void
     */
    private function saveBudget(string $dollars): void
    {
        $model = $this->newInstance(MonthlyBudgetBackend::class);
        $model->addData([
            'path' => 'hryvinskyi_llm/limits/monthly_budget',
            'value' => $dollars,
            'scope' => 'default',
            'scope_id' => 0,
        ]);
        $model->save();
    }
}
