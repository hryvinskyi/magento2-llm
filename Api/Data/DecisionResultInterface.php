<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * How a decision ended, and what the model answered.
 *
 * Valid by construction (built through DecisionResultFactoryInterface):
 * - an answered result holds exactly one answer for every question asked, keyed by question id, so a consumer
 *   handles *uncertain* and never a missing key; an answer to a question that was not asked is refused;
 * - a result that is not answered holds no answer;
 * - the reason is empty or matches Outcome::REASON_PATTERN, and an answered result has none;
 * - an answered result names the provider; the provider is empty or matches ProviderInterface::CODE_PATTERN;
 * - the model is empty or matches ProviderInterface::MODEL_PATTERN.
 *
 * @api
 */
interface DecisionResultInterface
{
    /**
     * How the call ended
     *
     * @return Outcome
     */
    public function getOutcome(): Outcome;

    /**
     * Why the call was not answered, as a code; empty when answered or when no code applies
     *
     * The code matches Outcome::REASON_PATTERN: one a protocol adapter names (`unauthorized`, `rate_limited`, a
     * transport failure's value) or one the core decides (`exception`, the code of what made an answer malformed).
     * Show a person wording of your own keyed by the code, never the code itself. The call's journal line carries
     * the same code.
     *
     * @return string
     */
    public function getReason(): string;

    /**
     * Question id => answer, one for every question asked; empty unless the outcome is answered
     *
     * @return array<string, AnswerInterface>
     */
    public function getAnswers(): array;

    /**
     * The answer to one question; null only for an id that was not asked, or when nothing was answered
     *
     * @param string $questionId
     * @return AnswerInterface|null
     */
    public function answer(string $questionId): ?AnswerInterface;

    /**
     * The thresholds the feature uses to turn the answers into verdicts
     *
     * @return ThresholdsInterface
     */
    public function getThresholds(): ThresholdsInterface;

    /**
     * Whether the probabilities are a writing model's own estimate rather than a decision model's
     *
     * @return bool
     */
    public function isEstimated(): bool;

    /**
     * Tokens the call spent; zero when nothing was answered
     *
     * @return UsageInterface
     */
    public function getUsage(): UsageInterface;

    /**
     * The code of the provider that was asked; empty when nothing was sent
     *
     * @return string
     */
    public function getProvider(): string;

    /**
     * The model that answered; empty when nothing was sent
     *
     * @return string
     */
    public function getModel(): string;
}
