<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The outcome, usage and validated content of one model turn.
 *
 * A tool stop carries at least one complete call and may carry text. A text stop carries nonblank text.
 * Truncated calls make the entire answer unusable. Unanswered results carry neither text nor tool calls.
 *
 * @phpstan-import-type ConversationToolCall from ConversationRequestInterface
 * @phpstan-import-type ConversationContinuation from ConversationRequestInterface
 * @api
 */
interface ConversationResultInterface
{
    public const STOP_TOOL_USE = 'tool_use';
    public const STOP_END_TURN = 'end_turn';
    public const STOP_MAX_TOKENS = 'max_tokens';

    /**
     * How the conversation turn ended.
     *
     * @return Outcome
     */
    public function getOutcome(): Outcome;

    /**
     * A machine-readable reason code when available on an unanswered result.
     *
     * @return string
     */
    public function getReason(): string;

    /**
     * The text the model returned.
     *
     * @return string
     */
    public function getText(): string;

    /**
     * Complete tool calls in model order.
     *
     * @return list<ConversationToolCall>
     */
    public function getToolCalls(): array;

    /**
     * The normalized stop reason, or the empty string for an unanswered result.
     *
     * @return ''|'tool_use'|'end_turn'|'max_tokens'
     */
    public function getStopReason(): string;

    /**
     * Opaque assistant context only for the provider that answered.
     *
     * @return ConversationContinuation|null
     */
    public function getContinuation(): ?array;

    /**
     * Tokens and attempts reported for the turn, including billed failures when known.
     *
     * @return UsageInterface
     */
    public function getUsage(): UsageInterface;

    /**
     * The provider code, or the empty string when unsent.
     *
     * @return string
     */
    public function getProvider(): string;

    /**
     * The model, or the empty string when unknown or unsent.
     *
     * @return string
     */
    public function getModel(): string;
}
