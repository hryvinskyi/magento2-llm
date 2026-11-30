<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What one call spent: the HTTP requests it sent and the tokens the provider reported. Every count is 0 or more.
 *
 * @api
 */
interface UsageInterface
{
    /**
     * Tokens the request used
     *
     * @return int
     */
    public function getInputTokens(): int;

    /**
     * Tokens the answer used
     *
     * @return int
     */
    public function getOutputTokens(): int;

    /**
     * HTTP requests actually sent for the call
     *
     * A retry counts, and so does each request of a call a protocol had to split into several; a call that sent
     * nothing counts 0.
     *
     * @return int
     */
    public function getRequests(): int;
}
