<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Model\Journal\Purger;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Hryvinskyi\Llm\Model\ResourceModel\CallLog as CallLogResource;
use Hryvinskyi\Llm\Model\ResourceModel\UsageDay;
use Hryvinskyi\Llm\Model\Usage\CallDetailInterface;
use Hryvinskyi\Llm\Model\Usage\CallDetails;
use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\CallLine;
use Hryvinskyi\Llm\Model\Usage\CallLog;
use Hryvinskyi\Llm\Model\Usage\CallLogInterface;
use Hryvinskyi\Llm\Model\Usage\CallLogStoreInterface;
use Hryvinskyi\Llm\Model\Usage\DailyUsage;
use Hryvinskyi\Llm\Model\Usage\DailyUsageInterface;
use Hryvinskyi\Llm\Model\Usage\FeatureUsage;
use Hryvinskyi\Llm\Model\Usage\FeatureUsageInterface;
use Hryvinskyi\Llm\Model\Usage\MonthSummary;
use Hryvinskyi\Llm\Model\Usage\MonthSummaryInterface;
use Hryvinskyi\Llm\Model\Usage\ProviderActivity;
use Hryvinskyi\Llm\Model\Usage\ProviderActivityInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayReaderInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayStoreInterface;
use Hryvinskyi\Llm\Model\Usage\UsageFiguresFactoryInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The usage read side through the real container and tables: every port resolves, the daily usage adds up in one
 * statement per call, the log pages by keyset newest first with the failed filter and one feature, a line's
 * detail splits a writing's request and says when its texts were purged. Every row is written inside the test's
 * transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class UsageReadSideTest extends TestCase
{
    use DeclaresTestProviders;

    protected function setUp(): void
    {
        $this->declareTestProviders();
        $this->connection()->delete($this->service(CallResource::class)->getMainTable());
        $this->connection()->delete($this->service(UsageDay::class)->getMainTable());
    }

    protected function tearDown(): void
    {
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

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function ports(): array
    {
        return [
            'month summary' => [MonthSummaryInterface::class, MonthSummary::class],
            'feature usage' => [FeatureUsageInterface::class, FeatureUsage::class],
            'daily usage' => [DailyUsageInterface::class, DailyUsage::class],
            'call log' => [CallLogInterface::class, CallLog::class],
            'call detail' => [CallDetailInterface::class, CallDetails::class],
            'provider activity' => [ProviderActivityInterface::class, ProviderActivity::class],
            'daily usage store' => [UsageDayStoreInterface::class, UsageDay::class],
            'daily usage reader' => [UsageDayReaderInterface::class, UsageDay::class],
            'journal reader' => [CallLogStoreInterface::class, CallLogResource::class],
        ];
    }

    public function testTheDailyUsageAddsUpPerDayAndFeature(): void
    {
        $store = $this->service(UsageDayStoreInterface::class);
        $today = gmdate('Y-m-d');
        $store->add($today, 'test_write', false, 300, 50, 400, false);
        $store->add($today, 'test_write', true, 200, 0, 100, true);
        $store->add($today, 'test_write', false, 10, 5, null, false);
        $store->add($today, 'test_other', false, 1, 1, 7, false);

        $reader = $this->service(UsageDayReaderInterface::class);

        self::assertSame(
            [
                'calls' => 3,
                'failed' => 1,
                'input_tokens' => 510,
                'output_tokens' => 55,
                'cost_nano' => 500,
                'unpriced' => 1,
                'estimated' => 1,
            ],
            $reader->totals($today, $today, 'test_write')
        );
        self::assertSame(4, $reader->totals($today, $today)['calls']);
        self::assertEqualsCanonicalizing(
            ['test_write', 'test_other'],
            array_keys($reader->byFeature($today, $today)),
            'A map by feature key, in no promised order.'
        );
        self::assertSame(507, $reader->byDay($today, $today)[$today]['cost_nano']);

        $month = gmdate('Y-m');
        $summary = $this->service(MonthSummaryInterface::class)->forMonth($month);
        self::assertSame(4, $summary->getCalls());
        self::assertSame(1, $summary->getFailed());
        $features = $this->service(FeatureUsageInterface::class)->forMonth($month);
        self::assertSame('test_write', $features[0]->getFeatureKey());
        self::assertSame(3, $features[0]->getCalls());
        $days = $this->service(DailyUsageInterface::class)->forMonth($month);
        self::assertSame($today, $days[count($days) - 1]->getDay());
        self::assertSame(4, $days[count($days) - 1]->getCalls());
    }

    public function testThirtyLinesAreThreePagesOfTenNewestFirst(): void
    {
        $ids = [];
        for ($n = 1; $n <= 30; $n++) {
            $ids[] = $this->line(
                $n % 2 === 0 ? 'test_even' : 'test_odd',
                $n % 5 === 0 ? 'failed' : 'answered',
                gmdate('Y-m-d H:i:s', time() - 3600 + $n)
            );
        }
        $log = $this->service(CallLogInterface::class);
        $figures = $this->service(UsageFiguresFactoryInterface::class);

        $first = $log->page($figures->callFilter(), null, 10);
        $second = $log->page($figures->callFilter(), $first->getNextBeforeCallId(), 10);
        $third = $log->page($figures->callFilter(), $second->getNextBeforeCallId(), 10);

        $newestFirst = array_reverse($ids);
        self::assertSame(array_slice($newestFirst, 0, 10), self::ids($first->getLines()));
        self::assertSame(array_slice($newestFirst, 10, 10), self::ids($second->getLines()));
        self::assertSame(array_slice($newestFirst, 20, 10), self::ids($third->getLines()));
        self::assertNull($third->getNextBeforeCallId());

        $failed = $log->page($figures->callFilter(true), null, 10);
        self::assertCount(6, $failed->getLines());
        self::assertSame(
            [Outcome::Failed],
            array_values(array_unique(array_map(
                static fn (CallLine $line): Outcome => $line->getOutcome(),
                $failed->getLines()
            ), SORT_REGULAR))
        );
        $odd = $log->page($figures->callFilter(false, 'test_odd'), null, 100);
        self::assertCount(15, $odd->getLines());
        self::assertSame('subject 29', $odd->getLines()[0]->getSubject());
        self::assertSame('admin', $odd->getLines()[0]->getActor());
        self::assertSame(3, $odd->getLines()[0]->getActorUserId());
    }

    public function testTheChipCountsAreThisMonthsDailyUsage(): void
    {
        $store = $this->service(UsageDayStoreInterface::class);
        $store->add(gmdate('Y-m-d'), 'test_feature', false, 1, 1, null, false);
        $store->add(gmdate('Y-m-d'), 'test_feature', true, 1, 1, null, false);

        $page = $this->service(CallLogInterface::class)->page(new CallFilter(true), null, 10);

        self::assertSame([2, 1], [$page->getMonthCalls(), $page->getMonthFailed()]);
    }

    #[Config('hryvinskyi_llm/journal/text_days', 7)]
    public function testTheTextsOfALineOlderThanTheirDaysArePurgedAndTheLineKept(): void
    {
        $old = $this->line('test_feature', 'answered', gmdate('Y-m-d H:i:s', time() - 10 * 86400));
        $young = $this->line('test_feature', 'answered', gmdate('Y-m-d H:i:s', time() - 3600));

        $this->service(Purger::class)->purge();

        $details = $this->service(CallDetailInterface::class);
        $purged = $details->get($old);
        self::assertTrue($purged->areTextsPurged());
        self::assertNull($purged->getInput());
        self::assertNull($purged->getAnswer());
        self::assertSame($old, $purged->getLine()->getCallId());
        $kept = $details->get($young);
        self::assertFalse($kept->areTextsPurged());
        self::assertSame('Joins the page views of one visit.', $kept->getInput());
        self::assertSame('Translate into German.', $kept->getInstructions());
        self::assertSame('Verbindet die Seitenaufrufe.', $kept->getAnswer());
    }

    public function testAnUnknownLineIsNotFoundAndAProvidersNewestLineIsKnown(): void
    {
        $this->line('test_feature', 'failed', gmdate('Y-m-d H:i:s', time() - 120));

        $last = $this->service(ProviderActivityInterface::class)->lastCall('test_provider');

        self::assertNotNull($last);
        self::assertSame(Outcome::Failed, $last->getOutcome());
        self::assertNull($this->service(ProviderActivityInterface::class)->lastCall('test_other'));
        $this->expectException(NoSuchEntityException::class);
        $this->service(CallDetailInterface::class)->get(PHP_INT_MAX);
    }

    /**
     * Write a journal line of a writing with both texts; its id
     *
     * @param string $feature
     * @param string $outcome
     * @param string $createdAt
     * @return int
     */
    private function line(string $feature, string $outcome, string $createdAt): int
    {
        $connection = $this->connection();
        $table = $this->service(CallResource::class)->getMainTable();
        $counted = $connection->fetchOne($connection->select()->from($table, ['COUNT(*)']));
        $count = is_numeric($counted) ? (int) $counted : 0;
        $connection->insert($table, [
            CallResource::FEATURE_KEY => $feature,
            CallResource::ABILITY => 'writing',
            CallResource::PROVIDER_CODE => 'test_provider',
            CallResource::MODEL => 'test-model',
            CallResource::OUTCOME => $outcome,
            CallResource::REASON => $outcome === 'answered' ? '' : 'unauthorized',
            CallResource::REQUESTS => 1,
            CallResource::INPUT_TOKENS => 214,
            CallResource::OUTPUT_TOKENS => 81,
            CallResource::DURATION_MS => 1100,
            CallResource::REQUEST_TEXT => '{"instructions":"Translate into German.",'
                . '"input":"Joins the page views of one visit."}',
            CallResource::ANSWER_TEXT => $outcome === 'answered' ? 'Verbindet die Seitenaufrufe.' : null,
            CallResource::ACTOR => 'admin',
            CallResource::ACTOR_USER_ID => 3,
            CallResource::SUBJECT => 'subject ' . ($count + 1),
            CallResource::CREATED_AT => $createdAt,
        ]);

        $id = $connection->fetchOne($connection->select()->from($table, ['MAX(' . CallResource::CALL_ID . ')']));

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * @param list<CallLine> $lines
     * @return list<int>
     */
    private static function ids(array $lines): array
    {
        return array_map(static fn (CallLine $line): int => $line->getCallId(), $lines);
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
