<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

/**
 * A protocol adapter reported an answer that is not one for the request that was sent.
 *
 * Internal to the makers, which turn it into a `malformed` result; it never reaches a consumer. The reason is
 * one of the malformed codes of CoreReasonInterface, which the result and the call's journal line carry.
 */
class MalformedAnswerException extends \RuntimeException
{
    /**
     * @param string $reason a code of CoreReasonInterface
     * @param string $message what was wrong, in plain English, for a log
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly string $reason,
        string $message,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The code the call's record carries
     *
     * @return string
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
