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
 * Creates usage values
 *
 * @api
 */
interface UsageFactoryInterface
{
    /**
     * What one call spent
     *
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $requests HTTP requests sent for the call, retries and split parts included
     * @return UsageInterface
     * @throws InvalidRequestException when a count is negative
     */
    public function create(int $inputTokens, int $outputTokens, int $requests = 1): UsageInterface;
}
