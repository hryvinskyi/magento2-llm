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
 * Creates writing results
 *
 * @api
 */
interface WritingResultFactoryInterface
{
    /**
     * A writing the model answered
     *
     * @param string $text what the model wrote
     * @param array<string,mixed>|null $data the decoded object, when the request had a schema and the answer
     *     matched it
     * @param UsageInterface $usage
     * @param string $provider the provider's code
     * @param string $model
     * @return WritingResultInterface
     * @throws InvalidRequestException
     */
    public function answered(
        string $text,
        ?array $data,
        UsageInterface $usage,
        string $provider,
        string $model
    ): WritingResultInterface;

    /**
     * A writing that ended with any outcome other than answered (refused is one of them)
     *
     * A caller passes a usage when the provider answered and reported the tokens it spent, but the answer could
     * not be used (malformed, refused, sometimes failed): the call was billed, and the result says so. Null means
     * nothing was spent or nothing is known; the result then carries a usage of zero tokens both ways. A protocol
     * adapter names the reason when it knows one (`unauthorized`, `rate_limited`, `server_error`, a transport
     * failure's value); the call's journal line carries the same code.
     *
     * @param Outcome $outcome
     * @param string $provider empty when nothing was sent
     * @param string $model empty when nothing was sent
     * @param UsageInterface|null $usage the tokens a call spent although its answer was unusable
     * @param string $reason why it was not answered, a code matching Outcome::REASON_PATTERN; empty when none applies
     * @return WritingResultInterface
     * @throws InvalidRequestException for Outcome::Answered, and for a reason outside Outcome::REASON_PATTERN
     */
    public function unanswered(
        Outcome $outcome,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): WritingResultInterface;
}
