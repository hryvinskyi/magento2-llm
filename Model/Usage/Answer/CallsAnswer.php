<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\CallLogInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The Usage page's request log, a page at a time, newest first: the page's rows, this month's counts beside the two
 * filters, and the id to ask the next page before (null on the last page)
 *
 * The rows never hold a request's texts; the request drawer asks for them line by line.
 *
 * @phpstan-import-type Line from CallLineAnswer
 * @phpstan-type CallsPage array{lines: list<Line>, counts: array{all: int, failed: int}, nextBefore: int|null}
 */
class CallsAnswer
{
    /**
     * @param CallLogInterface $log
     * @param CallLineAnswer $lines
     */
    public function __construct(
        private readonly CallLogInterface $log,
        private readonly CallLineAnswer $lines
    ) {
    }

    /**
     * A page of the log
     *
     * @param CallFilter $filter
     * @param int|null $before The id the page starts below; null for the newest lines
     * @param int $size From 1 to UsageQuery::MAX_PAGE_SIZE
     * @return CallsPage
     * @throws LocalizedException When the journal cannot be reached
     */
    public function page(CallFilter $filter, ?int $before, int $size): array
    {
        $page = $this->log->page($filter, $before, $size);
        $lines = [];
        foreach ($page->getLines() as $line) {
            $lines[] = $this->lines->of($line);
        }

        return [
            'lines' => $lines,
            'counts' => ['all' => $page->getMonthCalls(), 'failed' => $page->getMonthFailed()],
            'nextBefore' => $page->getNextBeforeCallId(),
        ];
    }
}
