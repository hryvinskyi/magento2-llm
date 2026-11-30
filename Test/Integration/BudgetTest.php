<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\FeatureAvailabilityInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Model\Budget\Budget;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\ResourceModel\Budget as BudgetResource;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The daily limit against the real table: the conditional count, a limit of 0, attempts added past the limit, and
 * what a consumer then learns. Everything runs inside the test's transaction and is rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class BudgetTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * 2030-06-15 10:00:00 UTC: a day no real count is kept for
     */
    private const MOMENT = 1907748000;

    protected function setUp(): void
    {
        $this->declareTestProviders();
    }

    protected function tearDown(): void
    {
        $this->forgetTestProviders();
    }

    public function testALimitOfThreeGivesThreeAttemptsAndTheRowSaysThree(): void
    {
        $budget = $this->budget();

        $answers = array_map(static fn (): bool => $budget->reserve('test_feature', 3), range(1, 5));

        self::assertSame([true, true, true, false, false], $answers);
        self::assertSame(3, $this->storedAttempts('test_feature'));
        self::assertSame(3, $budget->usedToday('test_feature'));
    }

    public function testALimitOfZeroAlwaysReservesAndIsStillCounted(): void
    {
        $budget = $this->budget();

        $answers = array_map(static fn (): bool => $budget->reserve('test_feature', 0), range(1, 4));

        self::assertSame([true, true, true, true], $answers);
        self::assertSame(4, $this->storedAttempts('test_feature'));
    }

    public function testAttemptsAddedPastTheLimitRefuseTheNextReserve(): void
    {
        $budget = $this->budget();
        self::assertTrue($budget->reserve('test_feature', 3));

        $budget->add('test_feature', 3);

        self::assertSame(4, $this->storedAttempts('test_feature'));
        self::assertFalse($budget->reserve('test_feature', 3));
        self::assertSame(4, $this->storedAttempts('test_feature'));
    }

    public function testTheNextUtcDayStartsANewRow(): void
    {
        $this->budget()->reserve('test_feature', 1);

        self::assertTrue($this->budget(self::MOMENT + 86400)->reserve('test_feature', 1));
        self::assertSame(1, $this->storedAttempts('test_feature', '2030-06-15'));
        self::assertSame(1, $this->storedAttempts('test_feature', '2030-06-16'));
    }

    public function testThePortResolvesToTheBudgetOverTheTable(): void
    {
        self::assertInstanceOf(Budget::class, $this->service(BudgetInterface::class));
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', 'sk-test-credential-b0d9'),
    ]
    public function testAFeatureThatSpentItsLimitTodayIsOverBudget(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create('test_write', true, null, null, 2)
        );
        $budget = $this->service(BudgetInterface::class);
        $availability = $this->service(FeatureAvailabilityInterface::class);

        $budget->reserve('test_write', 2);
        $oneLeft = $availability->refusalFor('test_write');
        $budget->reserve('test_write', 2);
        $noneLeft = $availability->refusalFor('test_write');

        self::assertNull($oneLeft);
        self::assertSame(Outcome::OverBudget, $noneLeft);
        self::assertSame(2, $budget->usedToday('test_write'), 'Asking reserved an attempt.');
    }

    /**
     * The budget on a clock that shows a fixed moment
     *
     * @param int $moment
     * @return BudgetInterface
     */
    private function budget(int $moment = self::MOMENT): BudgetInterface
    {
        $clock = new class ($moment) implements ClockInterface {
            public function __construct(private readonly int $moment)
            {
            }

            public function now(): int
            {
                return $this->moment;
            }

            public function monotonicMs(): int
            {
                return 0;
            }
        };

        return $this->newInstance(Budget::class, ['clock' => $clock]);
    }

    /**
     * The count stored for a feature and day, read straight from the table
     *
     * @param string $featureKey
     * @param string $day
     * @return int
     */
    private function storedAttempts(string $featureKey, string $day = '2030-06-15'): int
    {
        $resource = $this->service(BudgetResource::class);
        $connection = $resource->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The table of the daily limits cannot be reached.');
        }
        $attempts = $connection->fetchOne(
            $connection->select()
                ->from($resource->getMainTable(), [BudgetResource::ATTEMPTS])
                ->where(BudgetResource::FEATURE_KEY . ' = ?', $featureKey)
                ->where(BudgetResource::DAY . ' = ?', $day)
        );

        return is_numeric($attempts) ? (int) $attempts : 0;
    }
}
