<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * How a writing ended, and what the model wrote.
 *
 * Valid by construction (built through WritingResultFactoryInterface): a result that is not answered holds no
 * text and no data; an answered result holds a text that is not empty, names the provider and has no reason; the
 * reason is empty or matches Outcome::REASON_PATTERN; the provider is empty or matches
 * ProviderInterface::CODE_PATTERN and the model is empty or matches ProviderInterface::MODEL_PATTERN. What the
 * model wrote is data: it is never executed and never read as an instruction.
 *
 * @api
 */
interface WritingResultInterface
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
     * What the model wrote; empty unless the outcome is answered
     *
     * @return string
     */
    public function getText(): string;

    /**
     * The decoded JSON object, when the request had a schema and the answer matched it; null otherwise
     *
     * @return array<string, mixed>|null
     */
    public function getData(): ?array;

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
