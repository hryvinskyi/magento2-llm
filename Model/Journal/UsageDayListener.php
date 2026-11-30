<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Hryvinskyi\Llm\Api\CallListenerInterface;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Usage\UsageDayStoreInterface;
use Psr\Log\LoggerInterface;

/**
 * The module's second call listener: counts every call on its UTC day and feature, so a month's figures stay whole
 * however briefly the journal keeps its lines.
 *
 * - The day is the module's clock's, in UTC.
 * - A call that was not answered counts as failed; a call without a cost counts as unpriced, one whose cost was
 *   estimated as estimated.
 * - A failed write never fails a call: whatever is thrown is logged as critical and swallowed.
 */
class UsageDayListener implements CallListenerInterface
{
    /**
     * @param UsageDayStoreInterface $store
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly UsageDayStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function onCall(CallRecordInterface $call): void
    {
        try {
            $usage = $call->getUsage();
            $this->store->add(
                $this->calendar->day($this->clock->now()),
                $call->getFeatureKey(),
                !$call->getOutcome()->isAnswered(),
                $usage->getInputTokens(),
                $usage->getOutputTokens(),
                $call->getCostNano(),
                $call->isCostEstimated()
            );
        } catch (\Throwable $exception) {
            $this->logger->critical(
                'The AI daily usage could not count a call; the call itself was not affected.',
                [
                    'feature' => $call->getFeatureKey(),
                    'outcome' => $call->getOutcome()->value,
                    'exception' => $exception,
                ]
            );
        }
    }
}
