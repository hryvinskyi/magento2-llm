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
 * Creates an immutable result for one conversation turn.
 *
 * @api
 */
interface ConversationResultFactoryInterface
{
    /**
     * A complete, actionable answer.
     *
     * @param string $text
     * @param array<mixed> $toolCalls
     * @param string $stopReason
     * @param UsageInterface $usage
     * @param string $provider
     * @param string $model
     * @param array<mixed>|null $continuation provider-scoped assistant context
     * @return ConversationResultInterface
     * @throws InvalidRequestException
     */
    public function answered(
        string $text,
        array $toolCalls,
        string $stopReason,
        UsageInterface $usage,
        string $provider,
        string $model,
        ?array $continuation = null
    ): ConversationResultInterface;

    /**
     * An unusable answer or a turn that ended before an exchange. Null usage gives zero tokens and attempts.
     *
     * @param Outcome $outcome
     * @param string $provider
     * @param string $model
     * @param UsageInterface|null $usage
     * @param string $reason a code matching Outcome::REASON_PATTERN, or the empty string
     * @return ConversationResultInterface
     * @throws InvalidRequestException
     */
    public function unanswered(
        Outcome $outcome,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): ConversationResultInterface;
}
