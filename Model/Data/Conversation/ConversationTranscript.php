<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Conversation;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Neutral history and call/result correlation across one conversation.
 *
 * @phpstan-import-type ConversationMessage from ConversationRequestInterface
 * @phpstan-import-type ConversationToolCall from ConversationRequestInterface
 * @phpstan-import-type ConversationToolResult from ConversationRequestInterface
 * @phpstan-import-type ConversationTool from ConversationRequestInterface
 */
class ConversationTranscript
{
    private const MESSAGE_FIELDS = [
        'user' => ['content'],
        'assistant' => ['content', 'tool_calls', 'continuation'],
        'tool' => ['results'],
    ];

    /**
     * @param ConversationTools $tools
     * @param ConversationJson $json
     * @param ConversationTurnData $turnData
     */
    public function __construct(
        private readonly ConversationTools $tools,
        private readonly ConversationJson $json,
        private readonly ConversationTurnData $turnData
    ) {
    }

    /**
     * Validate the sequence and return the canonical transcript.
     *
     * @param mixed $messages
     * @param list<ConversationTool> $tools
     * @return list<ConversationMessage>
     */
    public function normalize(mixed $messages, array $tools): array
    {
        $entries = $this->json->boundedList($messages, ConversationRequestInterface::MAX_MESSAGES);
        $this->json->assertBounded(
            $entries,
            ConversationRequestInterface::MAX_HISTORY_BYTES,
            ConversationRequestInterface::MAX_HISTORY_JSON_DEPTH,
            InvalidRequestException::REASON_INPUT
        );
        $handled = [];
        $ids = [];
        $pending = [];
        foreach ($entries as $entry) {
            $message = $this->message($entry, $handled === [], $pending);
            $pending = [];
            if ($message['role'] === 'assistant') {
                $pending = $message['tool_calls'];
                $this->tools->assertCallsFit($pending, $tools);
                foreach ($pending as $call) {
                    if (isset($ids[$call['id']])) {
                        throw new InvalidRequestException(
                            InvalidRequestException::REASON_INPUT,
                            'A tool call ID cannot be repeated in a conversation.'
                        );
                    }
                    $ids[$call['id']] = true;
                }
            }
            $handled[] = $message;
        }
        $last = $handled[count($handled) - 1]['role'] ?? null;
        if ($last !== 'user' && $last !== 'tool') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'End the conversation request with a user message or completed tool results.'
            );
        }

        $this->json->assertSize(
            $handled,
            ConversationRequestInterface::MAX_HISTORY_BYTES,
            ConversationRequestInterface::MAX_HISTORY_JSON_DEPTH,
            InvalidRequestException::REASON_INPUT
        );

        return $handled;
    }

    /**
     * Return the transcript with mutable assistant values detached.
     *
     * @param list<ConversationMessage> $messages
     * @return list<ConversationMessage>
     */
    public function copy(array $messages): array
    {
        foreach ($messages as $index => $message) {
            if ($message['role'] !== 'assistant') {
                continue;
            }
            $message['tool_calls'] = $this->turnData->copyCalls($message['tool_calls']);
            if (isset($message['continuation'])) {
                $message['continuation'] = $this->turnData->copyContinuation($message['continuation']);
            }
            $messages[$index] = $message;
        }

        return $messages;
    }

    /**
     * Check the role, sequence and fields of one neutral message.
     *
     * @param mixed $entry
     * @param bool $first
     * @param list<ConversationToolCall> $pending
     * @return ConversationMessage
     */
    private function message(mixed $entry, bool $first, array $pending): array
    {
        $normalize = $this->normalizers();
        $fields = is_object($entry) ? (array) $entry : $entry;
        $role = is_array($fields) ? ($fields['role'] ?? null) : null;
        if (!is_string($role) || !isset($normalize[$role])) {
            throw new InvalidRequestException(InvalidRequestException::REASON_INPUT, 'Unknown conversation role.');
        }
        $this->assertSequence($role, $first, $pending !== []);

        return $normalize[$role]($this->json->record($entry, ['role'], self::MESSAGE_FIELDS[$role]), $pending);
    }

    /**
     * The message normalizers keyed by the roles in the neutral transcript.
     *
     * @return array<string,callable(array<string,mixed>,list<ConversationToolCall>): ConversationMessage>
     */
    private function normalizers(): array
    {
        return [
            'user' => $this->user(...),
            'assistant' => $this->assistant(...),
            'tool' => $this->tool(...),
        ];
    }

    /**
     * Require a user start and immediate tool results for any pending batch.
     *
     * @param string $role
     * @param bool $first
     * @param bool $pending
     * @return void
     */
    private function assertSequence(string $role, bool $first, bool $pending): void
    {
        if (($first && $role !== 'user') || (($role === 'tool') !== $pending)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'Start with a user message and follow each tool call batch immediately with its results.'
            );
        }
    }

    /**
     * Read user text.
     *
     * @param array<string,mixed> $entry
     * @return array{role:'user',content:string}
     */
    private function user(array $entry): array
    {
        $text = $entry['content'] ?? null;
        if (!is_string($text) || trim($text) === '') {
            throw new InvalidRequestException(InvalidRequestException::REASON_INPUT, 'A user message needs text.');
        }

        return ['role' => 'user', 'content' => $text];
    }

    /**
     * Read a complete assistant turn.
     *
     * @param array<string,mixed> $entry
     * @return array{role:'assistant',content:string,tool_calls:list<ConversationToolCall>,
     *     continuation?:array{provider:string,data:array<mixed>|\stdClass}}
     */
    private function assistant(array $entry): array
    {
        $text = $entry['content'] ?? null;
        $calls = $this->turnData->calls(array_key_exists('tool_calls', $entry) ? $entry['tool_calls'] : []);
        if (!is_string($text) || (trim($text) === '' && $calls === [])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'An assistant message needs text or complete tool calls.'
            );
        }
        $message = ['role' => 'assistant', 'content' => $text, 'tool_calls' => $calls];
        $continuation = $this->turnData->continuation($entry['continuation'] ?? null);
        if ($continuation !== null) {
            $message['continuation'] = $continuation;
        }

        return $message;
    }

    /**
     * Match each result to the corresponding pending call.
     *
     * @param array<string,mixed> $entry
     * @param list<ConversationToolCall> $pending
     * @return array{role:'tool',results:list<ConversationToolResult>}
     */
    private function tool(array $entry, array $pending): array
    {
        $results = $this->json->boundedList(
            $entry['results'] ?? null,
            ConversationRequestInterface::MAX_TOOL_CALLS
        );
        if (count($results) !== count($pending)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'Each tool call must have exactly one result.'
            );
        }
        $checked = [];
        foreach ($results as $index => $result) {
            $record = $this->json->record($result, ['tool_call_id', 'name', 'content', 'is_error']);
            $call = $pending[$index];
            $content = $record['content'];
            $error = $record['is_error'];
            if ($record['tool_call_id'] !== $call['id'] || $record['name'] !== $call['name']
                || !is_string($content) || !is_bool($error)
            ) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_INPUT,
                    'Tool results need matching IDs and names in call order, text and a boolean error flag.'
                );
            }
            $checked[] = [
                'tool_call_id' => $call['id'],
                'name' => $call['name'],
                'content' => $content,
                'is_error' => $error,
            ];
        }

        return ['role' => 'tool', 'results' => $checked];
    }
}
