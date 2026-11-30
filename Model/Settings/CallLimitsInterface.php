<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

/**
 * The limits every call keeps, as the store sets them: how long a call waits for its answer and how long that
 * answer may be.
 *
 * Each value is read when it is asked for, once per call, and is always usable: a stored value outside its range
 * reads as the default.
 */
interface CallLimitsInterface
{
    /**
     * The total timeout of a call's request when nothing is stored or the stored value is unusable
     */
    public const DEFAULT_TIMEOUT_SECONDS = 20;

    /**
     * The longest answer, in tokens, when nothing is stored or the stored value is unusable
     */
    public const DEFAULT_OUTPUT_CEILING = 400;

    /**
     * After how many seconds a call's request gives up: 1–HttpRequestInterface::MAX_TOTAL_SECONDS
     *
     * @return int
     */
    public function timeoutSeconds(): int;

    /**
     * The most tokens an answer may use: 1–WritingRequestInterface::MAX_OUTPUT_TOKENS
     *
     * @return int
     */
    public function outputCeiling(): int;
}
