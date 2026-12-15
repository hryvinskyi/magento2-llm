<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Money\CostInterface;

/**
 * What one ability adds to the flow every call runs through (CallFlow): which protocol adapter serves a request,
 * what the request sends and may be billed for, how the ability's results are built and checked, and what the
 * call's record says.
 *
 * Implementations hold no state between calls.
 *
 * @template TRequest of object
 * @template TResult of object
 */
interface AbilityCallInterface
{
    /**
     * The ability a feature must be registered with
     *
     * @return Ability
     */
    public function ability(): Ability;

    /**
     * Prepare the protocol call for the output cap that will be reserved
     *
     * Null when the provider's protocol has no adapter that can serve the ability.
     *
     * @param ConnectionInterface $connection
     * @param TRequest $request
     * @param ThresholdsInterface $thresholds
     * @return (\Closure(int): (\Closure(): TResult))|null
     */
    public function sender(
        ConnectionInterface $connection,
        object $request,
        ThresholdsInterface $thresholds
    ): ?\Closure;

    /**
     * What the request sends, for the estimate of its input tokens before the provider reports them
     *
     * @param TRequest $request
     * @return list<string>
     */
    public function sentTexts(object $request): array;

    /**
     * The most output tokens the request may be billed for, after the store's longest-answer ceiling
     *
     * @param TRequest $request
     * @return int
     */
    public function outputCap(object $request): int;

    /**
     * How a result ended
     *
     * @param TResult $result
     * @return Outcome
     */
    public function outcome(object $result): Outcome;

    /**
     * The reason a result names, untrusted when it comes from an adapter
     *
     * @param TResult $result
     * @return string
     */
    public function reason(object $result): string;

    /**
     * What a result says the call spent
     *
     * @param TResult $result
     * @return UsageInterface
     */
    public function usage(object $result): UsageInterface;

    /**
     * A result without an answer, built by the core
     *
     * @param Outcome $outcome any outcome but answered
     * @param ThresholdsInterface|null $thresholds the feature's; null when they could not be read
     * @param string $provider the provider asked; empty when nothing was sent
     * @param string $model the model asked; empty when nothing was sent
     * @param UsageInterface|null $usage what the provider reported spending; null when nothing is known
     * @param string $reason why it was not answered, a code matching Outcome::REASON_PATTERN; empty when none applies
     * @return TResult
     * @throws InvalidRequestException for Outcome::Answered, and for a reason outside the grammar
     */
    public function unanswered(
        Outcome $outcome,
        ?ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): object;

    /**
     * An adapter's answered result, rebuilt by the core for this request and this connection
     *
     * The rebuilt result names the connection's provider whatever the adapter said, and holds only what fits
     * the request that was sent.
     *
     * @param TRequest $request
     * @param TResult $result
     * @param ConnectionInterface $connection
     * @param ThresholdsInterface $thresholds
     * @return TResult
     * @throws MalformedAnswerException when the answer is not one for this request
     */
    public function answered(
        object $request,
        object $result,
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds
    ): object;

    /**
     * The record of a call that was tried, for the call listeners
     *
     * Its outcome, reason, usage, provider and model are the result's; its cost is the one the core worked out, and
     * who asked is the one the core read.
     *
     * @param string $featureKey
     * @param TRequest $request
     * @param TResult $result a result the core built
     * @param int $durationMs
     * @param CostInterface $cost
     * @param string $subject what the call was about, cleaned
     * @param string $actor who asked
     * @param int|null $actorUserId the admin user who asked; null for none
     * @return CallRecordInterface
     * @throws InvalidRequestException when a value breaks a rule of CallRecordInterface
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
    ): CallRecordInterface;
}
