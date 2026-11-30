<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\Outcome;

/**
 * How what came back from a provider ends a call without an answer to use: the outcome and the reason code.
 *
 * Valid by construction:
 * - the outcome is one a protocol adapter may end a call with: `timed_out`, `failed`, `malformed` or `refused`;
 *   never `answered`, and never one only the core decides (`off`, `not_configured`, `over_budget`);
 * - the reason is a code matching Outcome::REASON_PATTERN, never empty and never a text from the wire.
 *
 * Built through ExchangeEndingFactoryInterface. A protocol adapter hands both parts to the result it returns.
 *
 * @api
 */
interface ExchangeEndingInterface
{
    /**
     * How the call ended
     *
     * @return Outcome
     */
    public function getOutcome(): Outcome;

    /**
     * Why: a code matching Outcome::REASON_PATTERN
     *
     * @return string
     */
    public function getReason(): string;
}
