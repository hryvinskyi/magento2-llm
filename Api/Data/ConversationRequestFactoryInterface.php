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
 * Creates a validated, immutable conversation request.
 *
 * Decode JSON without associative mode to retain the distinction between empty objects and lists.
 * Message records, tool records and schema nodes also accept associative PHP arrays. Tool call inputs
 * use an object or an associative PHP array. Use an empty object for a call without arguments.
 *
 * @api
 */
interface ConversationRequestFactoryInterface
{
    /**
     * Build the request and check every historical call against the declared tools.
     *
     * @param string $system
     * @param array<mixed> $messages
     * @param array<mixed> $tools
     * @param int $maxOutputTokens
     * @return ConversationRequestInterface
     * @throws InvalidRequestException
     */
    public function create(
        string $system,
        array $messages,
        array $tools,
        int $maxOutputTokens
    ): ConversationRequestInterface;
}
