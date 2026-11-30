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
 * Creates writing requests
 *
 * @api
 */
interface WritingRequestFactoryInterface
{
    /**
     * Instructions and an input, answered with free text (no schema) or with JSON matching the schema
     *
     * @param string $instructions
     * @param string $input
     * @param array<string,mixed>|null $schema
     * @param int $maxOutputTokens
     * @return WritingRequestInterface
     * @throws InvalidRequestException when a value breaks the rules WritingRequestInterface states, an
     *     unsupported schema included
     */
    public function create(
        string $instructions,
        string $input,
        ?array $schema = null,
        int $maxOutputTokens = WritingRequestInterface::DEFAULT_MAX_OUTPUT_TOKENS
    ): WritingRequestInterface;
}
