<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Journal\Purger;
use Hryvinskyi\Llm\Model\ResourceModel\Budget as BudgetResource;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The purge against the real tables: lines kept 90 days as shipped, daily counts 35, and texts either kept as
 * long as their line (the shipped 90 days) or for fewer days the merchant set.
 *
 * The purge works on whole tables, so each test empties both first; that and everything else is rolled back with
 * the test's transaction.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class PurgerTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * 2030-06-15 12:00:00 UTC
     */
    private const NOW = 1907755200;

    protected function setUp(): void
    {
        $this->connection()->delete($this->service(CallResource::class)->getMainTable());
        $this->connection()->delete($this->service(BudgetResource::class)->getMainTable());
    }

    #[Config('hryvinskyi_llm/journal/text_days', 7)]
    public function testOldTextsAreEmptiedOldRowsDeletedAndYoungerOnesUntouched(): void
    {
        $young = $this->line('2030-06-08 12:00:01');
        $textsAged = $this->line('2030-06-08 11:59:59');
        $kept = $this->line('2030-03-17 12:00:00');
        $old = $this->line('2030-03-17 11:59:59');
        $this->dailyCount('2030-05-10');
        $this->dailyCount('2030-05-11');
        $this->dailyCount('2030-06-15');

        $touched = $this->purger()->purge();

        self::assertSame(
            ['texts' => 3, 'calls' => 1, 'budget' => 1],
            array_intersect_key($touched, ['texts' => 0, 'calls' => 0, 'budget' => 0])
        );
        self::assertSame(['asked', 'answered'], $this->texts($young));
        self::assertSame([null, null], $this->texts($textsAged));
        self::assertSame([null, null], $this->texts($kept));
        self::assertFalse($this->exists($old), 'A line older than the retention is still there.');
        self::assertSame(['2030-05-11', '2030-06-15'], $this->countedDays());
    }

    public function testWithTheShippedDaysTextsStayAsLongAsTheirLine(): void
    {
        $weekOld = $this->line('2030-06-08 11:59:59');
        $kept = $this->line('2030-03-17 12:00:00');
        $old = $this->line('2030-03-17 11:59:59');

        $touched = $this->purger()->purge();

        self::assertSame(1, $touched['texts'], 'Only the line about to be deleted loses its texts.');
        self::assertSame(1, $touched['calls']);
        self::assertSame(['asked', 'answered'], $this->texts($weekOld));
        self::assertSame(['asked', 'answered'], $this->texts($kept));
        self::assertFalse($this->exists($old));
    }

    public function testARunStopsAtItsBatchBoundAndTheNextRunGoesOn(): void
    {
        foreach (range(1, 5) as $day) {
            $this->line(sprintf('2030-01-%02d 00:00:00', $day));
        }
        $purger = $this->purger(2, 2);

        $first = $purger->purge();
        $remaining = $this->lineCount();
        $second = $purger->purge();

        self::assertSame(4, $first['calls']);
        self::assertSame(1, $remaining);
        self::assertSame(1, $second['calls']);
        self::assertSame(0, $this->lineCount());
    }

    /**
     * The purge on the test's moment
     *
     * @param int|null $batchSize
     * @param int|null $maxBatches
     * @return Purger
     */
    private function purger(?int $batchSize = null, ?int $maxBatches = null): Purger
    {
        $clock = new class (self::NOW) implements ClockInterface {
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
        $arguments = ['clock' => $clock];
        if ($batchSize !== null && $maxBatches !== null) {
            $arguments += ['batchSize' => $batchSize, 'maxBatches' => $maxBatches];
        }

        return $this->newInstance(Purger::class, $arguments);
    }

    /**
     * Write a journal line with both texts at a moment; its id
     *
     * @param string $createdAt
     * @return int
     */
    private function line(string $createdAt): int
    {
        $connection = $this->connection();
        $connection->insert($this->service(CallResource::class)->getMainTable(), [
            CallResource::FEATURE_KEY => 'test_feature',
            CallResource::ABILITY => 'writing',
            CallResource::PROVIDER_CODE => 'test_provider',
            CallResource::MODEL => 'test-model',
            CallResource::OUTCOME => 'answered',
            CallResource::REQUESTS => 1,
            CallResource::REQUEST_TEXT => 'asked',
            CallResource::ANSWER_TEXT => 'answered',
            CallResource::CREATED_AT => $createdAt,
        ]);

        return $this->idOf($createdAt);
    }

    /**
     * The id of the line written at a moment
     *
     * @param string $createdAt
     * @return int
     */
    private function idOf(string $createdAt): int
    {
        $id = $this->connection()->fetchOne(
            $this->connection()->select()
                ->from($this->service(CallResource::class)->getMainTable(), [CallResource::CALL_ID])
                ->where(CallResource::CREATED_AT . ' = ?', $createdAt)
        );

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * Write a daily count of the test feature
     *
     * @param string $day
     * @return void
     */
    private function dailyCount(string $day): void
    {
        $this->connection()->insert($this->service(BudgetResource::class)->getMainTable(), [
            BudgetResource::FEATURE_KEY => 'test_feature',
            BudgetResource::DAY => $day,
            BudgetResource::ATTEMPTS => 1,
        ]);
    }

    /**
     * Both texts of a line
     *
     * @param int $callId
     * @return array{0: mixed, 1: mixed}
     */
    private function texts(int $callId): array
    {
        $row = $this->connection()->fetchRow(
            $this->connection()->select()
                ->from($this->service(CallResource::class)->getMainTable())
                ->where(CallResource::CALL_ID . ' = ?', $callId)
        );
        if (!is_array($row)) {
            self::fail(sprintf('Line %d is gone.', $callId));
        }

        return [$row[CallResource::REQUEST_TEXT] ?? null, $row[CallResource::ANSWER_TEXT] ?? null];
    }

    /**
     * Whether a line is still there
     *
     * @param int $callId
     * @return bool
     */
    private function exists(int $callId): bool
    {
        $count = $this->connection()->fetchOne(
            $this->connection()->select()
                ->from($this->service(CallResource::class)->getMainTable(), ['COUNT(*)'])
                ->where(CallResource::CALL_ID . ' = ?', $callId)
        );

        return is_numeric($count) && (int) $count > 0;
    }

    /**
     * How many journal lines there are
     *
     * @return int
     */
    private function lineCount(): int
    {
        $count = $this->connection()->fetchOne(
            $this->connection()->select()->from($this->service(CallResource::class)->getMainTable(), ['COUNT(*)'])
        );

        return is_numeric($count) ? (int) $count : -1;
    }

    /**
     * The days counted for the test feature, in order
     *
     * @return list<string>
     */
    private function countedDays(): array
    {
        $days = $this->connection()->fetchCol(
            $this->connection()->select()
                ->from($this->service(BudgetResource::class)->getMainTable(), [BudgetResource::DAY])
                ->order(BudgetResource::DAY)
        );

        return array_values(array_map(static fn ($day): string => is_scalar($day) ? (string) $day : '', $days));
    }

    /**
     * The connection both tables are written through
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
