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
 * Creates connection test results
 *
 * @api
 */
interface ConnectionTestResultFactoryInterface
{
    /**
     * A test result
     *
     * @param ConnectionTestReason $reason
     * @param ConnectionRefusal|null $refusal only with `not_configured` or `credential_required`
     * @param list<string> $models the validated ids of a listed answer
     * @param bool $listed only with `ok`
     * @param string $origin where the test went or would have gone; empty when nowhere
     * @return ConnectionTestResultInterface
     * @throws InvalidRequestException when a refusal comes with another reason, a list with another reason than
     *     `ok`, models without a list, an id that is not a model name, an id twice, more than
     *     ConnectionTestResultInterface::MAX_MODELS ids, or an origin that is not `scheme://host[:port]`
     */
    public function create(
        ConnectionTestReason $reason,
        ?ConnectionRefusal $refusal = null,
        array $models = [],
        bool $listed = false,
        string $origin = ''
    ): ConnectionTestResultInterface;
}
