<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The reason codes the core itself decides, as a result's getReason() and its journal line carry them.
 *
 * A consumer keys its own wording on these codes. The set of reasons is open: the codes protocol adapters share
 * (`unauthorized`, `rate_limited`, `cut_off`, …) are ProtocolReasonInterface's, a transport failure's value is a
 * reason itself, and a code only one adapter names is that adapter's to document, not this type's. Every code
 * matches Outcome::REASON_PATTERN. The results that send nothing name what stopped them, as a feature's state
 * does: `off` names MODULE_OFF or FEATURE_OFF; `not_configured` names CREDENTIAL_REFUSED when the provider refused
 * the stored key, and no reason otherwise; `over_budget` names the limit that refused the call, DAILY_LIMIT or
 * MONTHLY_BUDGET.
 *
 * @api
 */
interface CoreReasonInterface
{
    /**
     * `off`: the AI module is switched off, so every feature is; nothing was sent
     */
    public const MODULE_OFF = 'module_off';

    /**
     * `off`: the feature is switched off; nothing was sent
     */
    public const FEATURE_OFF = 'feature_off';

    /**
     * `not_configured`: the provider refused the stored credential on an earlier call and is not called until a
     * credential is saved for it, a connection test with the stored credential passes, or another call to it is
     * answered; nothing was sent
     */
    public const CREDENTIAL_REFUSED = 'credential_refused';

    /**
     * `failed`: the protocol adapter threw; the call's details are in the log, without any credential
     */
    public const EXCEPTION = 'exception';

    /**
     * `failed`: the adapter answered with an outcome only the core decides (off, not configured, over budget)
     */
    public const OUTCOME = 'outcome';

    /**
     * `failed`: the feature's settings or its protocol adapter could not be read; nothing was sent
     */
    public const SETTINGS = 'settings';

    /**
     * `failed`: the call could not be priced, or the month's money or today's count of the feature's daily limit
     * could not be reached; nothing was sent
     */
    public const BUDGET = 'budget';

    /**
     * `over_budget`: the feature has spent the attempts of its daily limit for the UTC day; nothing was sent
     */
    public const DAILY_LIMIT = 'daily_limit';

    /**
     * `over_budget`: the call's reservation does not fit what is left of the month's money budget; nothing was sent
     */
    public const MONTHLY_BUDGET = 'monthly_budget';

    /**
     * `failed`: a choice has more options than one answer schema of a writing model can hold; nothing was sent
     */
    public const TOO_MANY_OPTIONS = 'too_many_options';

    /**
     * `failed`: the state and the questions are too long for a writing model's input; nothing was sent
     */
    public const INPUT = 'input';

    /**
     * `malformed`: the decision's answers were not exactly one per question asked
     */
    public const ANSWERS = 'answers';

    /**
     * `malformed`: an answer to a choice named an option the question did not offer
     */
    public const OPTION = 'option';

    /**
     * `malformed`: the answer named a model that is not a model name
     */
    public const MODEL = 'model';

    /**
     * `malformed`: the writing's data does not match the schema the request gave
     */
    public const SCHEMA = 'schema';

    /**
     * `malformed`: the writing was answered with an empty text
     */
    public const EMPTY_TEXT = 'empty_text';
}
