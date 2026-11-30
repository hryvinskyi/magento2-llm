<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;

/**
 * Makes a token count a provider reported safe to keep.
 *
 * A protocol adapter decides which fields of a provider's answer count tokens; this decides what a count is:
 * - one count is an integer from 0 to MAX; anything else a decoded answer can hold (a negative number, a float, a
 *   numeric string, a number past MAX, null, a list) counts 0, never a guess;
 * - several counts are each made safe that way, then summed, and a sum past MAX is kept at MAX.
 *
 * @api
 */
interface TokenCountsInterface
{
    /**
     * The largest count kept: what the call journal can hold
     */
    public const MAX = CallRecordInterface::MAX_COUNT;

    /**
     * One count as a provider's decoded answer holds it
     *
     * @param mixed $value
     * @return int from 0 to MAX
     */
    public function read(mixed $value): int;

    /**
     * Several counts, each read as read() does, summed and kept at MAX at most
     *
     * @param list<mixed> $values
     * @return int from 0 to MAX
     */
    public function sum(array $values): int;
}
