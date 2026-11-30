<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

/**
 * The core could not put a request into a form a provider accepts, so nothing was sent.
 *
 * Thrown by the core's own decision through a writing model before its first request leaves; internal to the
 * makers, which turn it into a `failed` result with the reason as its code. It never reaches a consumer.
 */
class CallNotSentException extends \RuntimeException
{
    /**
     * @param string $reason CoreReasonInterface::TOO_MANY_OPTIONS or CoreReasonInterface::INPUT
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
