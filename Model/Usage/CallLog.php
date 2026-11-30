<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;

/**
 * The journal a page at a time, newest first, by keyset on the line's id: a page asks one line more than its size
 * to know whether another page follows, and the next page starts below the last id shown. The counts beside the
 * two filters come from this month's daily usage (the month the module's clock is in), so they stay whole however
 * briefly the journal keeps its lines.
 */
class CallLog implements CallLogInterface
{
    /**
     * @param CallLogStoreInterface $store
     * @param UsageDayReaderInterface $usage
     * @param CallLines $lines
     * @param MonthCalendar $months
     * @param UtcCalendar $calendar
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly CallLogStoreInterface $store,
        private readonly UsageDayReaderInterface $usage,
        private readonly CallLines $lines,
        private readonly MonthCalendar $months,
        private readonly UtcCalendar $calendar,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * @inheritDoc
     */
    public function page(CallFilter $filter, ?int $beforeCallId, int $size): CallLogPage
    {
        if ($size < 1 || $size > self::MAX_PAGE_SIZE) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PAGE_SIZE,
                sprintf('A page of the call log holds from 1 to %d lines; %d were asked.', self::MAX_PAGE_SIZE, $size)
            );
        }
        $rows = $this->store->page($filter->isFailedOnly(), $filter->getFeatureKey(), $beforeCallId, $size + 1);
        $more = count($rows) > $size;
        $lines = [];
        foreach (array_slice($rows, 0, $size) as $row) {
            $lines[] = $this->lines->fromRow($row);
        }
        $last = $lines === [] ? null : $lines[count($lines) - 1];
        $month = $this->months->currentMonth();
        $totals = $this->usage->totals(
            $this->calendar->day($this->months->firstInstantOf($month)),
            $this->calendar->day($this->months->firstInstantAfter($month) - 1),
            $filter->getFeatureKey()
        );

        return $this->figures->callLogPage(
            $lines,
            $totals['calls'],
            $totals['failed'],
            $more && $last !== null ? $last->getCallId() : null
        );
    }
}
