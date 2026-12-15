<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolPoolInterface;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTools;
use Hryvinskyi\Llm\Model\Money\CostInterface;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;

/**
 * Prepares a conversation exchange and checks the next turn against its transcript and tools.
 *
 * @implements AbilityCallInterface<ConversationRequestInterface, ConversationResultInterface>
 * @phpstan-import-type ConversationToolCall from ConversationRequestInterface
 */
class ConversationCall implements AbilityCallInterface
{
    /**
     * @param ConversationProtocolPoolInterface $protocols
     * @param ConversationResultFactoryInterface $results
     * @param ConversationTools $tools
     * @param CallRecordFactoryInterface $records
     * @param ConversationTexts $texts
     * @param CallLimitsInterface $callLimits
     * @param ConversationRequestFactoryInterface $requests
     */
    public function __construct(
        private readonly ConversationProtocolPoolInterface $protocols,
        private readonly ConversationResultFactoryInterface $results,
        private readonly ConversationTools $tools,
        private readonly CallRecordFactoryInterface $records,
        private readonly ConversationTexts $texts,
        private readonly CallLimitsInterface $callLimits,
        private readonly ConversationRequestFactoryInterface $requests
    ) {
    }

    /**
     * @inheritDoc
     */
    public function ability(): Ability
    {
        return Ability::Conversation;
    }

    /**
     * @inheritDoc
     */
    public function sender(ConnectionInterface $connection, object $request, ThresholdsInterface $thresholds): ?\Closure
    {
        $protocol = $this->protocols->conversation($connection->getProvider()->getProtocol());
        if ($protocol === null) {
            return null;
        }

        return function (int $cap) use ($protocol, $connection, $request): \Closure {
            $sent = $cap === $request->getMaxOutputTokens() ? $request : $this->requests->create(
                $request->getSystem(),
                $request->getMessages(),
                $request->getTools(),
                $cap
            );

            return static fn (): ConversationResultInterface => $protocol->converse($connection, $sent);
        };
    }

    /**
     * @inheritDoc
     */
    public function sentTexts(object $request): array
    {
        return $this->texts->sentTexts($request);
    }

    /**
     * @inheritDoc
     */
    public function outputCap(object $request): int
    {
        return min($request->getMaxOutputTokens(), $this->callLimits->outputCeiling());
    }

    /**
     * @inheritDoc
     */
    public function outcome(object $result): Outcome
    {
        return $result->getOutcome();
    }

    /**
     * @inheritDoc
     */
    public function reason(object $result): string
    {
        return $result->getReason();
    }

    /**
     * @inheritDoc
     */
    public function usage(object $result): UsageInterface
    {
        return $result->getUsage();
    }

    /**
     * @inheritDoc
     */
    public function unanswered(
        Outcome $outcome,
        ?ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): object {
        return $this->results->unanswered($outcome, $provider, $model, $usage, $reason);
    }

    /**
     * @inheritDoc
     */
    public function answered(
        object $request,
        object $result,
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds
    ): object {
        $provider = $connection->getProvider()->getCode();
        try {
            $model = $result->getModel();
            $continuation = $result->getContinuation();
            $answer = $this->results->answered(
                $result->getText(),
                $result->getToolCalls(),
                $result->getStopReason(),
                $result->getUsage(),
                $provider,
                $model !== '' ? $model : $connection->getModel(),
                ($continuation['provider'] ?? null) === $provider ? $continuation : null
            );
            $calls = $answer->getToolCalls();
            $this->tools->assertCallsFit($calls, $request->getTools());
            $this->assertNewCallIds($request, $calls);

            return $answer;
        } catch (InvalidRequestException $exception) {
            throw new MalformedAnswerException(
                $exception->getReason(),
                'A conversation adapter returned a turn that does not fit the request.',
                $exception
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function record(
        string $featureKey,
        object $request,
        object $result,
        int $durationMs,
        CostInterface $cost,
        string $subject = '',
        string $actor = '',
        ?int $actorUserId = null
    ): CallRecordInterface {
        return $this->records->create(
            $featureKey,
            Ability::Conversation,
            $result->getOutcome(),
            $result->getUsage(),
            $durationMs,
            $result->getProvider(),
            $result->getModel(),
            $result->getReason(),
            false,
            $this->texts->journalRequest($request),
            $result->getOutcome()->isAnswered() ? $this->texts->journalAnswer($result) : null,
            $cost->getNano(),
            $cost->isEstimated(),
            $cost->getSource(),
            $actor,
            $actorUserId,
            $subject
        );
    }

    /**
     * Keep call identifiers unique across the full transcript.
     *
     * @param ConversationRequestInterface $request
     * @param list<ConversationToolCall> $calls
     * @return void
     */
    private function assertNewCallIds(ConversationRequestInterface $request, array $calls): void
    {
        if ($calls === []) {
            return;
        }
        $priorIds = [];
        foreach ($request->getMessages() as $message) {
            foreach ($message['tool_calls'] ?? [] as $call) {
                $priorIds[$call['id']] = true;
            }
        }
        foreach ($calls as $call) {
            if (isset($priorIds[$call['id']])) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_INPUT,
                    'An assistant turn must use call IDs that are new to the transcript.'
                );
            }
        }
    }
}
