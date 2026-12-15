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
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Model\Money\CostInterface;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;
use Hryvinskyi\Llm\Model\Settings\ThresholdRules;

/**
 * The decision's part of a call.
 *
 * A provider is served by its protocol's decision adapter when the protocol has one, else by the core's
 * generated decision over its writing adapter — the result is then marked estimated — else not at all. An answered
 * result is rebuilt for the request that was sent: one answer per question asked and none to a question that was
 * not, each naming only offered options; otherwise the answer is malformed. Whether the result is estimated
 * follows from which adapter served it, never from what the adapter claims.
 *
 * What a decision sends is counted as the generated decision's prompt: its instructions and the document of the
 * state and every question. A decision adapter of its own sends less, so the estimate errs high. It may be billed
 * for the writing default of output tokens, lowered to the store's longest-answer setting.
 *
 * @implements AbilityCallInterface<\Hryvinskyi\Llm\Api\Data\DecisionRequestInterface, DecisionResultInterface>
 */
class DecisionCall implements AbilityCallInterface
{
    /**
     * @param ProtocolPoolInterface $protocols
     * @param GeneratedDecisionFactoryInterface $generatedDecisions
     * @param DecisionResultFactoryInterface $results
     * @param ThresholdsFactoryInterface $thresholds
     * @param CallRecordFactoryInterface $records
     * @param CallTexts $texts
     * @param DecisionPrompt $prompt
     * @param CallLimitsInterface $callLimits
     */
    public function __construct(
        private readonly ProtocolPoolInterface $protocols,
        private readonly GeneratedDecisionFactoryInterface $generatedDecisions,
        private readonly DecisionResultFactoryInterface $results,
        private readonly ThresholdsFactoryInterface $thresholds,
        private readonly CallRecordFactoryInterface $records,
        private readonly CallTexts $texts,
        private readonly DecisionPrompt $prompt,
        private readonly CallLimitsInterface $callLimits
    ) {
    }

    /**
     * @inheritDoc
     */
    public function ability(): Ability
    {
        return Ability::Decision;
    }

    /**
     * @inheritDoc
     */
    public function sender(ConnectionInterface $connection, object $request, ThresholdsInterface $thresholds): ?\Closure
    {
        $protocol = $this->protocolFor($connection);

        return $protocol === null
            ? null
            : static fn (): \Closure => static fn (): DecisionResultInterface =>
                $protocol->decide($connection, $request, $thresholds);
    }

    /**
     * @inheritDoc
     *
     * A document that cannot be written as JSON is counted as the state alone.
     */
    public function sentTexts(object $request): array
    {
        try {
            $input = $this->prompt->input($request, $request->getQuestions());
        } catch (\JsonException) {
            $input = $request->getState();
        }

        return [$this->prompt->instructions(), $input];
    }

    /**
     * @inheritDoc
     */
    public function outputCap(object $request): int
    {
        return min(WritingRequestInterface::DEFAULT_MAX_OUTPUT_TOKENS, $this->callLimits->outputCeiling());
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
     *
     * Without the feature's thresholds the result carries the module's defaults.
     */
    public function unanswered(
        Outcome $outcome,
        ?ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): object {
        return $this->results->unanswered(
            $outcome,
            $thresholds ?? $this->thresholds->create(ThresholdRules::DEFAULT_YES_AT, ThresholdRules::DEFAULT_NO_AT),
            $provider,
            $model,
            $usage,
            $reason
        );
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
        $model = $result->getModel();
        try {
            return $this->results->answered(
                $request,
                $result->getAnswers(),
                $thresholds,
                $result->getUsage(),
                $connection->getProvider()->getCode(),
                $model !== '' ? $model : $connection->getModel(),
                $this->estimates($connection)
            );
        } catch (InvalidRequestException $exception) {
            throw new MalformedAnswerException(
                $exception->getReason(),
                'A decision adapter answered with a result that is not one for the request sent: '
                . $exception->getMessage(),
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
            Ability::Decision,
            $result->getOutcome(),
            $result->getUsage(),
            $durationMs,
            $result->getProvider(),
            $result->getModel(),
            $result->getReason(),
            $result->isEstimated(),
            $this->texts->decisionRequest($request),
            $result->getOutcome()->isAnswered() ? $this->texts->decisionAnswer($result) : null,
            $cost->getNano(),
            $cost->isEstimated(),
            $cost->getSource(),
            $actor,
            $actorUserId,
            $subject
        );
    }

    /**
     * The adapter that serves a decision over the connection; null when its protocol has none
     *
     * @param ConnectionInterface $connection
     * @return DecisionProtocolInterface|null
     */
    private function protocolFor(ConnectionInterface $connection): ?DecisionProtocolInterface
    {
        $protocol = $connection->getProvider()->getProtocol();
        $decision = $this->protocols->decision($protocol);
        if ($decision !== null) {
            return $decision;
        }
        $writing = $this->protocols->writing($protocol);

        return $writing === null ? null : $this->generatedDecisions->over($writing);
    }

    /**
     * Whether the connection's decisions are a writing model's estimate: its protocol has no decision adapter
     *
     * @param ConnectionInterface $connection
     * @return bool
     */
    private function estimates(ConnectionInterface $connection): bool
    {
        return $this->protocols->decision($connection->getProvider()->getProtocol()) === null;
    }
}
