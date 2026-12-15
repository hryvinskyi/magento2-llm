<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Instructions, a neutral transcript and the tools declared for a single model turn.
 *
 * A transcript starts with a user and ends with a user or a completed tool batch. Each assistant call
 * batch is followed by one tool message with all results in call order. IDs are unique in the transcript.
 * Consecutive user messages are valid. A continuation is opaque and can be used only by its named provider,
 * after the protocol checks it against the neutral assistant turn.
 *
 * @phpstan-type ConversationToolCall array{id:string,name:string,input:\stdClass}
 * @phpstan-type ConversationToolResult array{tool_call_id:string,name:string,content:string,is_error:bool}
 * @phpstan-type ConversationContinuation array{provider:string,data:array<mixed>|\stdClass}
 * @phpstan-type ConversationMessage (
 *     array{role:'user',content:string}
 *     |array{role:'assistant',content:string,tool_calls:list<ConversationToolCall>,continuation?:ConversationContinuation}
 *     |array{role:'tool',results:list<ConversationToolResult>}
 * )
 * @phpstan-type ConversationTool array{name:string,description:string,input_schema:array<string,mixed>}
 * @api
 */
interface ConversationRequestInterface
{
    public const MAX_SYSTEM_LENGTH = WritingRequestInterface::MAX_INSTRUCTIONS_LENGTH;
    public const MAX_OUTPUT_TOKENS = WritingRequestInterface::MAX_OUTPUT_TOKENS;
    public const DEFAULT_MAX_OUTPUT_TOKENS = WritingRequestInterface::DEFAULT_MAX_OUTPUT_TOKENS;
    public const MAX_HISTORY_BYTES = 500000;
    public const MAX_MESSAGES = 128;
    public const MAX_TOOLS_BYTES = 65536;
    public const MAX_TOOLS = 32;
    public const MAX_TOOL_CALLS = 24;
    public const MAX_CONTINUATION_BYTES = 65536;
    public const MAX_JSON_DEPTH = 24;
    public const MAX_HISTORY_JSON_DEPTH = self::MAX_JSON_DEPTH + 3;
    public const TOOL_NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_-]{0,63}$/D';
    public const TOOL_CALL_ID_PATTERN = '/^[A-Za-z0-9_][A-Za-z0-9_.:-]{0,127}$/D';

    /**
     * The nonblank system instructions in UTF-8.
     *
     * @return string
     */
    public function getSystem(): string;

    /**
     * The neutral transcript. A tool call's input retains nested JSON objects and lists.
     *
     * @return list<ConversationMessage>
     */
    public function getMessages(): array;

    /**
     * The declared tools. An empty properties map is a JSON object.
     *
     * @return list<ConversationTool>
     */
    public function getTools(): array;

    /**
     * The requested output cap, within 1–64 000 tokens. Store settings may lower it.
     *
     * @return int
     */
    public function getMaxOutputTokens(): int;
}
