<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\CallLine;
use Hryvinskyi\Llm\Model\Usage\CallLines;
use Hryvinskyi\Llm\Model\Usage\CallLog;
use Hryvinskyi\Llm\Model\Usage\CallLogInterface;
use Hryvinskyi\Llm\Model\Usage\ProviderActivity;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLogStore;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageDays;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFigures;
use PHPUnit\Framework\TestCase;

/**
 * The journal a page at a time, newest first by keyset, with this month's counts; and a provider's newest line.
 * The clock reads 15 November 2026.
 */
class CallLogTest extends TestCase
{
    use AssertsRefusal;

    private const NOW = 1794700800;

    /**
     * @var CallLogStore
     */
    private CallLogStore $store;
    /**
     * @var UsageDays
     */
    private UsageDays $usage;

    protected function setUp(): void
    {
        $this->store = new CallLogStore();
        $this->usage = new UsageDays();
        for ($id = 1; $id <= 25; $id++) {
            $this->store->add($id, [
                'feature_key' => $id % 2 === 0 ? 'test_even' : 'test_odd',
                'outcome' => $id % 5 === 0 ? 'timed_out' : 'answered',
            ]);
        }
    }

    public function testPagesWalkFromTheNewestLineDownByKeyset(): void
    {
        $log = $this->log();
        $filter = new CallFilter();

        $first = $log->page($filter, null, 10);
        $second = $log->page($filter, $first->getNextBeforeCallId(), 10);
        $third = $log->page($filter, $second->getNextBeforeCallId(), 10);

        self::assertSame(range(25, 16), self::ids($first->getLines()));
        self::assertSame(16, $first->getNextBeforeCallId());
        self::assertSame(range(15, 6), self::ids($second->getLines()));
        self::assertSame(range(5, 1), self::ids($third->getLines()));
        self::assertNull($third->getNextBeforeCallId(), 'The last page says so.');
        self::assertSame([false, '', null, 11], $this->store->pages[0], 'A page asks one line more than its size.');
    }

    public function testAPageThatEndsExactlyOnTheLastLineIsTheLast(): void
    {
        $page = $this->log()->page(new CallFilter(), 11, 10);

        self::assertSame(range(10, 1), self::ids($page->getLines()));
        self::assertNull($page->getNextBeforeCallId());
    }

    public function testTheFailedFilterAndOneFeatureAreHandedToTheStore(): void
    {
        $failed = $this->log()->page(new CallFilter(true), null, 10);
        $odd = $this->log()->page(new CallFilter(false, 'test_odd'), null, 3);

        self::assertSame([25, 20, 15, 10, 5], self::ids($failed->getLines()));
        self::assertSame([25, 23, 21], self::ids($odd->getLines()));
        self::assertSame(21, $odd->getNextBeforeCallId(), 'The next page starts below the last line shown.');
    }

    public function testTheCountsAreThisMonthsDailyUsageOfTheFilteredFeature(): void
    {
        $this->usage->add('2026-11-02', 'test_odd', false, 1, 1, 1, false);
        $this->usage->add('2026-11-14', 'test_odd', true, 1, 1, 1, false);
        $this->usage->add('2026-11-14', 'test_even', true, 1, 1, 1, false);
        $this->usage->add('2026-10-31', 'test_odd', true, 1, 1, 1, false);

        $all = $this->log()->page(new CallFilter(), null, 1);
        $odd = $this->log()->page(new CallFilter(true, 'test_odd'), null, 1);

        self::assertSame([3, 2], [$all->getMonthCalls(), $all->getMonthFailed()]);
        self::assertSame([2, 1], [$odd->getMonthCalls(), $odd->getMonthFailed()]);
    }

    public function testALineCarriesEverythingButItsTexts(): void
    {
        $this->store->add(30, [
            'created_at' => '2026-11-14 13:41:17',
            'feature_key' => 'test_feature',
            'provider_code' => 'test_provider',
            'model' => 'test-model',
            'outcome' => 'timed_out',
            'reason' => 'timeout',
            'input_tokens' => 351,
            'output_tokens' => 0,
            'duration_ms' => 20000,
            'cost_nano' => 351000,
            'cost_estimated' => true,
            'cost_source' => 'manual',
            'actor' => 'admin',
            'actor_user_id' => 4,
            'subject' => 'wishlist_guest',
        ], 'asked', null);

        $line = $this->log()->page(new CallFilter(), null, 1)->getLines()[0];

        self::assertSame(30, $line->getCallId());
        self::assertSame('2026-11-14 13:41:17', $line->getCreatedAt());
        self::assertSame('test_feature', $line->getFeatureKey());
        self::assertSame('test_provider', $line->getProviderCode());
        self::assertSame('test-model', $line->getModel());
        self::assertSame(Outcome::TimedOut, $line->getOutcome());
        self::assertSame('timeout', $line->getReason());
        self::assertSame(351, $line->getInputTokens());
        self::assertSame(0, $line->getOutputTokens());
        self::assertSame(20000, $line->getDurationMs());
        self::assertSame(351000, $line->getCostNano());
        self::assertTrue($line->isCostEstimated());
        self::assertSame(PriceSource::Manual, $line->getCostSource());
        self::assertSame('admin', $line->getActor());
        self::assertSame(4, $line->getActorUserId());
        self::assertSame('wishlist_guest', $line->getSubject());
    }

    public function testAnOutcomeOrPriceSourceTheModuleDoesNotKnowReadsAsFailedAndUnpriced(): void
    {
        $this->store->add(30, ['outcome' => 'exploded', 'cost_nano' => 5, 'cost_source' => 'rumour']);

        $line = $this->log()->page(new CallFilter(), null, 1)->getLines()[0];

        self::assertSame(Outcome::Failed, $line->getOutcome());
        self::assertNull($line->getCostSource());
        self::assertNull($line->getCostNano());
    }

    public function testASizeOutsideItsRangeIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PAGE_SIZE,
            fn () => $this->log()->page(new CallFilter(), null, 0)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_PAGE_SIZE,
            fn () => $this->log()->page(new CallFilter(), null, CallLogInterface::MAX_PAGE_SIZE + 1)
        );
        self::assertCount(25, $this->log()->page(new CallFilter(), null, CallLogInterface::MAX_PAGE_SIZE)->getLines());
    }

    public function testAFilterForAKeyOutsideTheGrammarIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_FEATURE_KEY,
            static fn () => new CallFilter(false, 'Not A Key')
        );
    }

    public function testAProvidersNewestLineSaysWhenAndHow(): void
    {
        $this->store->add(40, ['provider_code' => 'test_other', 'created_at' => '2026-11-14 13:40:00']);
        $this->store->add(41, [
            'provider_code' => 'test_other',
            'created_at' => '2026-11-14 13:58:02',
            'outcome' => 'failed',
        ]);
        $activity = new ProviderActivity($this->store, new UsageFigures());

        $last = $activity->lastCall('test_other');

        self::assertNotNull($last);
        self::assertSame('2026-11-14 13:58:02', $last->getCreatedAt());
        self::assertSame(Outcome::Failed, $last->getOutcome());
        self::assertNull($activity->lastCall('test_unused'));
    }

    private function log(): CallLog
    {
        $clock = new Clock(self::NOW);

        return new CallLog(
            $this->store,
            $this->usage,
            new CallLines(new UsageFigures()),
            new MonthCalendar($clock),
            new UtcCalendar(),
            new UsageFigures()
        );
    }

    /**
     * @param list<CallLine> $lines
     * @return list<int>
     */
    private static function ids(array $lines): array
    {
        return array_map(static fn (CallLine $line): int => $line->getCallId(), $lines);
    }
}
