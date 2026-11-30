<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

/**
 * One page of the journal, newest line first, with what the month counted for the log's two filters; built through
 * UsageFiguresFactoryInterface
 */
class CallLogPage
{
    /**
     * @param list<CallLine> $lines
     * @param int $monthCalls
     * @param int $monthFailed
     * @param int|null $nextBeforeCallId
     */
    public function __construct(
        private readonly array $lines,
        private readonly int $monthCalls,
        private readonly int $monthFailed,
        private readonly ?int $nextBeforeCallId = null
    ) {
    }

    /**
     * The page's lines, newest first
     *
     * @return list<CallLine>
     */
    public function getLines(): array
    {
        return $this->lines;
    }

    /**
     * Calls this month, of the feature the page is filtered to or of every feature
     *
     * @return int
     */
    public function getMonthCalls(): int
    {
        return $this->monthCalls;
    }

    /**
     * Calls this month that were not answered, of the feature the page is filtered to or of every feature
     *
     * @return int
     */
    public function getMonthFailed(): int
    {
        return $this->monthFailed;
    }

    /**
     * The id to ask the next page before; null when this page is the last
     *
     * @return int|null
     */
    public function getNextBeforeCallId(): ?int
    {
        return $this->nextBeforeCallId;
    }
}
