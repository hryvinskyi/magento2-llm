<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Model\ResourceModel\Spend as SpendResource;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * Two database sessions reserve the last of a month's budget: exactly one gets it.
 *
 * The second session is a connection of its own (a second ResourceConnection opens a new one). One process cannot
 * wait on itself, so the race is taken apart into what makes it safe:
 * - while one session holds the month's row, the other's reservation waits (and, with a one-second lock wait,
 *   gives up) instead of reserving beside it;
 * - once the holder commits, the other sums the holder's reservation and is refused what no longer fits;
 * - a session whose open transaction read the reservations before another session reserved still sees that
 *   reservation when it reserves: the reservation's reads lock, so they read the latest committed rows.
 * The sessions must see each other's commits, so this test runs without the isolating transaction: the rows of
 * its month are deleted before and after.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(false),
]
class SpendRaceTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * A month no real spend is kept for
     */
    private const MONTH = '2001-03';
    private const NOW = '2001-03-10 09:00:00';
    private const EXPIRES_AT = '2001-03-10 09:01:10';
    private const BUDGET = 1000;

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

    public function testAReservationWaitsWhileAnotherSessionHoldsTheMonthAndThenSeesWhatItReserved(): void
    {
        $first = $this->firstStore();
        $second = $this->secondStore();
        $first->settle(null, self::MONTH, 0);
        $holder = $this->connectionOf($first);
        $this->connectionOf($second)->query('SET SESSION innodb_lock_wait_timeout = 1');

        $holder->beginTransaction();
        try {
            $holder->fetchOne(
                $holder->select()
                    ->from($first->getMainTable(), [SpendResource::SPENT_NANO])
                    ->where(SpendResource::MONTH . ' = ?', self::MONTH)
                    ->forUpdate(true)
            );
            $holder->insert($first->getTable(SpendResource::RESERVATION_TABLE), [
                SpendResource::MONTH => self::MONTH,
                SpendResource::AMOUNT_NANO => 600,
                SpendResource::EXPIRES_AT => self::EXPIRES_AT,
            ]);
            $waited = false;
            try {
                $second->reserve(self::MONTH, 600, self::BUDGET, self::NOW, self::EXPIRES_AT);
            } catch (\Throwable) {
                $waited = true;
            }
            $holder->commit();
        } catch (\Throwable $exception) {
            $holder->rollBack();
            throw $exception;
        }

        self::assertTrue($waited, 'The second session reserved while the first held the month.');
        self::assertNull(
            $second->reserve(self::MONTH, 600, self::BUDGET, self::NOW, self::EXPIRES_AT),
            'After the first session committed, the second still found room for the same money.'
        );
        self::assertNotNull($second->reserve(self::MONTH, 400, self::BUDGET, self::NOW, self::EXPIRES_AT));
        self::assertSame(self::BUDGET, $first->reserved(self::MONTH, self::NOW));
    }

    public function testTheLastCentsGoToExactlyOneOfTwoSessions(): void
    {
        $first = $this->firstStore();
        $second = $this->secondStore();

        self::assertNotNull($first->reserve(self::MONTH, 700, self::BUDGET, self::NOW, self::EXPIRES_AT));
        $secondGotIt = $second->reserve(self::MONTH, 300, self::BUDGET, self::NOW, self::EXPIRES_AT);
        $firstGotIt = $first->reserve(self::MONTH, 300, self::BUDGET, self::NOW, self::EXPIRES_AT);

        self::assertNotNull($secondGotIt);
        self::assertNull($firstGotIt, 'Both sessions got the last of the budget.');
        self::assertSame(self::BUDGET, $second->reserved(self::MONTH, self::NOW));
    }

    public function testASnapshotOpenedBeforeAnotherSessionReservedCannotSpendTheSameMoney(): void
    {
        $first = $this->firstStore();
        $second = $this->secondStore();
        $first->settle(null, self::MONTH, 0);
        $connection = $this->connectionOf($first);

        $connection->beginTransaction();
        try {
            $seen = $first->reserved(self::MONTH, self::NOW);
            $secondGotIt = $second->reserve(self::MONTH, 600, self::BUDGET, self::NOW, self::EXPIRES_AT);
            $firstGotIt = $first->reserve(self::MONTH, 600, self::BUDGET, self::NOW, self::EXPIRES_AT);
        } finally {
            $connection->rollBack();
        }

        self::assertSame(0, $seen, 'The first session did not see the month empty.');
        self::assertNotNull($secondGotIt);
        self::assertNull($firstGotIt, 'The first session reserved money it had only read about.');
        self::assertSame(600, $second->reserved(self::MONTH, self::NOW));
    }

    /**
     * The tables on the container's own connection
     *
     * @return SpendResource
     */
    private function firstStore(): SpendResource
    {
        return $this->service(SpendResource::class);
    }

    /**
     * The tables on a connection of their own
     *
     * @return SpendResource
     */
    private function secondStore(): SpendResource
    {
        $this->secondSession ??= $this->newInstance(ResourceConnection::class);

        return $this->newInstance(SpendResource::class, [
            'context' => $this->newInstance(Context::class, ['resource' => $this->secondSession]),
        ]);
    }

    /**
     * A resource's connection
     *
     * @param SpendResource $store
     * @return AdapterInterface
     */
    private function connectionOf(SpendResource $store): AdapterInterface
    {
        $connection = $store->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The tables of the monthly budget cannot be reached.');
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
     * Delete the test month's spend and reservations, committed
     *
     * @return void
     */
    private function deleteTestRows(): void
    {
        $store = $this->firstStore();
        $connection = $this->connectionOf($store);
        $connection->delete($store->getTable(SpendResource::RESERVATION_TABLE), [
            SpendResource::MONTH . ' = ?' => self::MONTH,
        ]);
        $connection->delete($store->getMainTable(), [SpendResource::MONTH . ' = ?' => self::MONTH]);
    }
}
