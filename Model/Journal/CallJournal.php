<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Hryvinskyi\Llm\Api\CallListenerInterface;
use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Hryvinskyi\Llm\Model\Transport\Redactor;
use Psr\Log\LoggerInterface;

/**
 * The module's own call listener: writes one journal line per call, so a merchant can see what the store sent and
 * spent.
 *
 * - A failed write never fails a call: whatever is thrown is logged as critical and swallowed.
 * - Texts are kept unless the merchant switches that off (they are kept by default, emptied after the text days).
 *   With the setting off both texts are written empty (null), whatever the record carries. With it on the request
 *   text is kept, and the answer text only for an answered call: what an endpoint sent back in a call that failed,
 *   was malformed or was refused is never stored.
 * - Both texts, the subject and the reason pass the redactor with every stored credential named before they are
 *   written; a reason the redactor would change is written empty, since a code cannot hold the mark.
 * - Conversation text that cannot be safely redacted is omitted while the rest of the line is written.
 * - Who asked (the actor the core read, and an admin user's id) is written as the record carries it.
 * - The cost is written as the record carries it: the amount at the price the call had, whether it was estimated
 *   and where the price came from, or nothing when the call was not priced.
 * - The line is stamped with the module's clock, in UTC.
 */
class CallJournal implements CallListenerInterface
{
    /**
     * @param CallStoreInterface $store
     * @param JournalSettingsInterface $settings
     * @param CallRecordFactoryInterface $recordFactory
     * @param Redactor $redactor
     * @param StoredCredentials $credentials
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CallStoreInterface $store,
        private readonly JournalSettingsInterface $settings,
        private readonly CallRecordFactoryInterface $recordFactory,
        private readonly Redactor $redactor,
        private readonly StoredCredentials $credentials,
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
            $this->store->append($this->asStored($call), $this->calendar->dateTime($this->clock->now()));
        } catch (\Throwable $exception) {
            $this->logger->critical(
                'The AI call journal could not write a line; the call itself was not affected.',
                [
                    'feature' => $call->getFeatureKey(),
                    'outcome' => $call->getOutcome()->value,
                    'exception' => $exception,
                ]
            );
        }
    }

    /**
     * The record as the journal stores it: texts as the setting allows, everything that may quote text redacted
     *
     * @param CallRecordInterface $call
     * @return CallRecordInterface
     */
    private function asStored(CallRecordInterface $call): CallRecordInterface
    {
        $secrets = $this->credentials->all();
        $keepTexts = $this->settings->keepsTexts();
        $structured = $call->getAbility() === Ability::Conversation;
        $reason = $call->getReason();
        $request = $keepTexts ? $this->redacted($call->getRequestText(), $secrets, $structured) : null;
        $answer = $keepTexts && $call->getOutcome()->isAnswered()
            ? $this->redacted($call->getAnswerText(), $secrets, $structured)
            : null;

        return $this->recordFactory->create(
            $call->getFeatureKey(),
            $call->getAbility(),
            $call->getOutcome(),
            $call->getUsage(),
            $call->getDurationMs(),
            $call->getProviderCode(),
            $call->getModel(),
            $this->redactor->redact($reason, $secrets) === $reason ? $reason : '',
            $call->isEstimated(),
            $request,
            $answer,
            $call->getCostNano(),
            $call->isCostEstimated(),
            $call->getCostSource(),
            $call->getActor(),
            $call->getActorUserId(),
            $this->redactor->redact($call->getSubject(), $secrets)
        );
    }

    /**
     * A text without the secrets, or null if absent or unsafe to keep
     *
     * @param string|null $text
     * @param list<string> $secrets
     * @param bool $structured
     * @return string|null
     */
    private function redacted(?string $text, #[\SensitiveParameter] array $secrets, bool $structured): ?string
    {
        if ($text === null) {
            return null;
        }
        if (!$structured) {
            return $this->redactor->redact($text, $secrets);
        }

        try {
            return $this->redactor->redactJson($text, $secrets);
        } catch (\JsonException) {
            return null;
        }
    }
}
