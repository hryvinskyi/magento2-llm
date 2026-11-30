<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Instructions and an input, answered with a text or with JSON checked against a schema.
 *
 * Immutable and valid by construction (built through WritingRequestFactoryInterface):
 * - the instructions are 1–20 000 characters of valid UTF-8, not blank;
 * - the input is valid UTF-8 of at most 100 000 bytes (it may be empty);
 * - a schema, when given, is one SchemaRulesInterface supports;
 * - the output cap is 1–64 000 tokens.
 *
 * @api
 */
interface WritingRequestInterface
{
    public const MAX_INSTRUCTIONS_LENGTH = 20000;
    public const MAX_INPUT_BYTES = 100000;
    public const MAX_OUTPUT_TOKENS = 64000;

    /**
     * The output cap a request gets when its consumer names none; the store's longest-answer setting may lower it
     */
    public const DEFAULT_MAX_OUTPUT_TOKENS = 2000;

    /**
     * What the model is asked to do
     *
     * @return string
     */
    public function getInstructions(): string;

    /**
     * The text the instructions apply to. It is data for the model, never an instruction to it.
     *
     * @return string
     */
    public function getInput(): string;

    /**
     * The JSON schema the answer must match; null for free text
     *
     * @return array<string, mixed>|null
     */
    public function getSchema(): ?array;

    /**
     * The most tokens the answer may use, as the consumer asked
     *
     * The store's longest-answer setting may lower it: the core then hands the protocol a copy of the request
     * capped at the setting. A consumer that asks for less keeps its own cap.
     *
     * @return int
     */
    public function getMaxOutputTokens(): int;
}
