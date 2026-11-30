<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Journal\JournalSettingsInterface;
use Hryvinskyi\Llm\Model\Maker\CallTexts;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * One journal line with its texts.
 *
 * A writing's request is split back into its input and its instructions by CallTexts, which wrote it; anything
 * else is shown whole as the input. The texts count as purged when neither is there and the line is older than the
 * days texts are kept now, by the module's clock in UTC.
 */
class CallDetails implements CallDetailInterface
{
    /**
     * @param CallLogStoreInterface $store
     * @param CallLines $lines
     * @param CallTexts $texts
     * @param JournalSettingsInterface $settings
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly CallLogStoreInterface $store,
        private readonly CallLines $lines,
        private readonly CallTexts $texts,
        private readonly JournalSettingsInterface $settings,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * @inheritDoc
     */
    public function get(int $callId): CallDetail
    {
        $found = $this->store->find($callId);
        if ($found === null) {
            throw new NoSuchEntityException(__('The AI call journal has no line %1.', $callId));
        }
        $line = $this->lines->fromRow($found['line']);
        $request = $found['request_text'];
        $answer = $found['answer_text'];
        $parts = $request === null ? null : $this->texts->writingRequestParts($request);

        return $this->figures->callDetail(
            $line,
            $request === null && $answer === null && $this->outlivedTexts($line),
            $parts === null ? $request : $parts['input'],
            $parts === null ? null : $parts['instructions'],
            $answer
        );
    }

    /**
     * Whether the line is older than the days texts are kept
     *
     * @param CallLine $line
     * @return bool
     */
    private function outlivedTexts(CallLine $line): bool
    {
        $keptSince = $this->calendar->dateTime(
            $this->calendar->daysBefore($this->clock->now(), $this->settings->textDays())
        );

        return $line->getCreatedAt() < $keptSince;
    }
}
