<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates decision results
 *
 * @api
 */
interface DecisionResultFactoryInterface
{
    /**
     * A decision the model answered.
     *
     * The request is the one that was sent: the result refuses to be built unless it holds exactly one answer
     * for each of its questions, and each readable answer only names options its question offered.
     *
     * @param DecisionRequestInterface $request
     * @param array<string,AnswerInterface> $answers question id => answer
     * @param ThresholdsInterface $thresholds
     * @param UsageInterface $usage
     * @param string $provider the provider's code
     * @param string $model
     * @param bool $estimated whether the probabilities are a writing model's own estimate
     * @return DecisionResultInterface
     * @throws InvalidRequestException
     */
    public function answered(
        DecisionRequestInterface $request,
        array $answers,
        ThresholdsInterface $thresholds,
        UsageInterface $usage,
        string $provider,
        string $model,
        bool $estimated
    ): DecisionResultInterface;

    /**
     * A decision that ended with any outcome other than answered (refused is one of them)
     *
     * A caller passes a usage when the provider answered and reported the tokens it spent, but the answer could
     * not be used (malformed, refused, sometimes failed): the call was billed, and the result says so. Null means
     * nothing was spent or nothing is known; the result then carries a usage of zero tokens both ways. A protocol
     * adapter names the reason when it knows one (`unauthorized`, `rate_limited`, `server_error`, a transport
     * failure's value); the call's journal line carries the same code.
     *
     * @param Outcome $outcome
     * @param ThresholdsInterface $thresholds
     * @param string $provider empty when nothing was sent
     * @param string $model empty when nothing was sent
     * @param UsageInterface|null $usage the tokens a call spent although its answer was unusable
     * @param string $reason why it was not answered, a code matching Outcome::REASON_PATTERN; empty when none applies
     * @return DecisionResultInterface
     * @throws InvalidRequestException for Outcome::Answered, and for a reason outside Outcome::REASON_PATTERN
     */
    public function unanswered(
        Outcome $outcome,
        ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): DecisionResultInterface;
}
