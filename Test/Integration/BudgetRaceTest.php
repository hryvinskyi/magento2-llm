<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Model\Budget\Budget;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetStoreInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\ResourceModel\Budget as BudgetResource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * Two database sessions ask for the last attempt of a day: exactly one gets it.
 *
 * The second session is a connection of its own (a second ResourceConnection opens a new one), and it reserves
 * between the first session's look at the count and the first session's conditional update. The two sessions must
 * see each other's commits, so this test runs without the isolating transaction: every statement commits, and the
 * test deletes the rows of its feature on its day before and after.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(false),
]
class BudgetRaceTest extends TestCase
{
    use DeclaresTestProviders;

    private const FEATURE = 'test_feature';

    /**
     * 2001-03-10 09:00:00 UTC: a day no real count is kept for
     */
    private const MOMENT = 984214800;
    private const DAY = '2001-03-10';
    private const LIMIT = 3;

    /**
     * @var ResourceConnection|null
     */
    private ?ResourceConnection $secondSession = null;

    protected function setUp(): void
    {
        $this->deleteTestRows();
    }

    protected function tearDown(): void
    {
        $this->deleteTestRows();
        $this->secondSession?->closeConnection();
        $this->secondSession = null;
    }

    public function testTheSecondStoreTalksThroughAnotherSession(): void
    {
        self::assertNotSame(
            $this->sessionId($this->connectionOf($this->firstStore())),
            $this->sessionId($this->connectionOf($this->secondStore()))
        );
    }

    public function testTheLastAttemptGoesToExactlyOneWhenTheOtherReservesBetweenOpenAndCount(): void
    {
        $first = $this->firstStore();
        $second = $this->budgetOver($this->secondStore());
        $this->spendAllButOne($this->budgetOver($first));
        $secondGotIt = null;
        $interleaved = new class ($first, static function () use ($second, &$secondGotIt): void {
            $secondGotIt = $second->reserve(self::FEATURE, self::LIMIT);
        }) implements BudgetStoreInterface {
            /**
             * @param BudgetStoreInterface $inner
             * @param \Closure(): void $between what happens after the day is open and before the count
             */
            public function __construct(
                private readonly BudgetStoreInterface $inner,
                private readonly \Closure $between
            ) {
            }

            public function openDay(string $featureKey, string $day): void
            {
                $this->inner->openDay($featureKey, $day);
            }

            public function takeOne(string $featureKey, string $day, int $dailyLimit): bool
            {
                ($this->between)();

                return $this->inner->takeOne($featureKey, $day, $dailyLimit);
            }

            public function count(string $featureKey, string $day, int $attempts): void
            {
                $this->inner->count($featureKey, $day, $attempts);
            }

            public function attempts(string $featureKey, string $day): int
            {
                return $this->inner->attempts($featureKey, $day);
            }
        };

        $firstGotIt = $this->budgetOver($interleaved)->reserve(self::FEATURE, self::LIMIT);

        self::assertTrue($secondGotIt, 'The second session did not get the last attempt it asked for first.');
        self::assertFalse($firstGotIt, 'Both sessions got the last attempt.');
        self::assertSame(self::LIMIT, $this->storedAttempts());
    }

    public function testACountReadInsideAnOpenTransactionCannotSpendTheLastAttempt(): void
    {
        $first = $this->firstStore();
        $second = $this->budgetOver($this->secondStore());
        $this->spendAllButOne($this->budgetOver($first));
        $connection = $this->connectionOf($first);

        $connection->beginTransaction();
        try {
            $seen = $first->attempts(self::FEATURE, self::DAY);
            $secondGotIt = $second->reserve(self::FEATURE, self::LIMIT);
            $firstGotIt = $first->takeOne(self::FEATURE, self::DAY, self::LIMIT);
        } finally {
            $connection->rollBack();
        }

        self::assertSame(self::LIMIT - 1, $seen, 'The first session did not see one attempt left.');
        self::assertTrue($secondGotIt);
        self::assertFalse($firstGotIt, 'The first session spent an attempt it had only read about.');
        self::assertSame(self::LIMIT, $this->storedAttempts());
    }

    public function testTwoSessionsOpeningTheSameNewDayBothSucceedAndShareOneRow(): void
    {
        $this->firstStore()->openDay(self::FEATURE, self::DAY);
        $this->secondStore()->openDay(self::FEATURE, self::DAY);

        self::assertTrue($this->budgetOver($this->secondStore())->reserve(self::FEATURE, 1));
        self::assertFalse($this->budgetOver($this->firstStore())->reserve(self::FEATURE, 1));
        self::assertSame(1, $this->storedAttempts());
    }

    /**
     * Spend every attempt of the day but one, committed
     *
     * @param BudgetInterface $budget
     * @return void
     */
    private function spendAllButOne(BudgetInterface $budget): void
    {
        for ($attempt = 1; $attempt < self::LIMIT; $attempt++) {
            self::assertTrue($budget->reserve(self::FEATURE, self::LIMIT));
        }
        self::assertSame(self::LIMIT - 1, $this->storedAttempts());
    }

    /**
     * The table on the container's own connection
     *
     * @return BudgetResource
     */
    private function firstStore(): BudgetResource
    {
        return $this->service(BudgetResource::class);
    }

    /**
     * The table on a connection of its own
     *
     * @return BudgetResource
     */
    private function secondStore(): BudgetResource
    {
        $this->secondSession ??= $this->newInstance(ResourceConnection::class);

        return $this->newInstance(BudgetResource::class, [
            'context' => $this->newInstance(Context::class, ['resource' => $this->secondSession]),
        ]);
    }

    /**
     * The budget over a store, on the test's fixed moment
     *
     * @param BudgetStoreInterface $store
     * @return BudgetInterface
     */
    private function budgetOver(BudgetStoreInterface $store): BudgetInterface
    {
        $clock = new class (self::MOMENT) implements ClockInterface {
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

        return $this->newInstance(Budget::class, ['store' => $store, 'clock' => $clock]);
    }

    /**
     * The count of the test's feature and day, read on a fresh statement of the container's connection
     *
     * @return int
     */
    private function storedAttempts(): int
    {
        return $this->firstStore()->attempts(self::FEATURE, self::DAY);
    }

    /**
     * A resource's connection
     *
     * @param BudgetResource $store
     * @return AdapterInterface
     */
    private function connectionOf(BudgetResource $store): AdapterInterface
    {
        $connection = $store->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The table of the daily limits cannot be reached.');
        }

        return $connection;
    }

    /**
     * The database's id of a connection's session
     *
     * @param AdapterInterface $connection
     * @return string
     */
    private function sessionId(AdapterInterface $connection): string
    {
        return (string) $connection->fetchOne('SELECT CONNECTION_ID()');
    }

    /**
     * Delete the test feature's row of the test day, committed
     *
     * @return void
     */
    private function deleteTestRows(): void
    {
        $store = $this->firstStore();
        $this->connectionOf($store)->delete($store->getMainTable(), [
            BudgetResource::FEATURE_KEY . ' = ?' => self::FEATURE,
            BudgetResource::DAY . ' = ?' => self::DAY,
        ]);
    }
}
