<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * How one call to a language model ended.
 *
 * Every expected refusal is an outcome, never an exception:
 * - `answered`: the model answered and the answer could be read;
 * - `off`: the feature is switched off, nothing was sent;
 * - `not_configured`: no provider, model, credential or protocol adapter can serve the feature, nothing was sent;
 * - `over_budget`: the feature has spent its attempts for the day, or the call does not fit what is left of the
 *   month's money budget, nothing was sent;
 * - `timed_out`: the provider did not answer in time;
 * - `failed`: the request could not be completed (transport, provider error, anything an adapter threw);
 * - `malformed`: the provider answered with a body that cannot be read, or that does not match the schema asked for;
 * - `refused`: the model declined to answer.
 *
 * An outcome other than answered may come with a reason: a machine code that says why (a provider's
 * `unauthorized`, a transport's `timeout`, the core's `exception`). It matches REASON_PATTERN, is never a sentence
 * that came from outside, and is empty when there is none. What a person is shown is the reader's own wording keyed
 * by the code, never the code itself or a text from the wire.
 *
 * @api
 */
enum Outcome: string
{
    /**
     * Grammar of a reason code: a lower-case letter, then up to 31 lower-case letters, digits or underscores
     */
    public const REASON_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/D';

    case Answered = 'answered';
    case Off = 'off';
    case NotConfigured = 'not_configured';
    case OverBudget = 'over_budget';
    case TimedOut = 'timed_out';
    case Failed = 'failed';
    case Malformed = 'malformed';
    case Refused = 'refused';

    /**
     * Whether the call produced an answer that can be used
     *
     * @return bool
     */
    public function isAnswered(): bool
    {
        return $this === self::Answered;
    }
}
