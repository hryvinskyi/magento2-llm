<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Conversation;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use stdClass;

/**
 * Assistant turn data shared by submitted transcripts and model responses.
 *
 * @phpstan-import-type ConversationToolCall from ConversationRequestInterface
 * @phpstan-import-type ConversationContinuation from ConversationRequestInterface
 */
class ConversationTurnData
{
    /**
     * @param ConversationJson $json
     */
    public function __construct(private readonly ConversationJson $json)
    {
    }

    /**
     * Normalize a complete batch with distinct IDs.
     *
     * @param mixed $toolCalls already checked for JSON types, size and depth
     * @return list<ConversationToolCall>
     */
    public function calls(mixed $toolCalls): array
    {
        $batch = [];
        $ids = [];
        foreach ($this->json->boundedList($toolCalls, ConversationRequestInterface::MAX_TOOL_CALLS) as $entry) {
            $call = $this->json->record($entry, ['id', 'name', 'input']);
            $id = $call['id'];
            $name = $call['name'];
            $input = $this->json->objects($call['input']);
            if (!is_string($id) || preg_match(ConversationRequestInterface::TOOL_CALL_ID_PATTERN, $id) !== 1
                || !is_string($name) || preg_match(ConversationRequestInterface::TOOL_NAME_PATTERN, $name) !== 1
                || !$input instanceof stdClass || isset($ids[$id])
            ) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_INPUT,
                    'Each tool call needs a unique ID, a tool name and an object input.'
                );
            }
            $ids[$id] = true;
            $batch[] = ['id' => $id, 'name' => $name, 'input' => $input];
        }

        return $batch;
    }

    /**
     * Validate the provider scope and size of opaque context.
     *
     * @param mixed $value
     * @return ConversationContinuation|null
     */
    public function continuation(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        $continuation = $this->json->record($value, ['provider', 'data']);
        $provider = $continuation['provider'];
        $data = $continuation['data'];
        if (!is_string($provider) || preg_match(ProviderInterface::CODE_PATTERN, $provider) !== 1
            || (!is_array($data) && !$data instanceof stdClass)
        ) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'A continuation requires a provider code and JSON context.'
            );
        }

        $continuation = ['provider' => $provider, 'data' => $data];
        $this->json->assertBounded(
            $continuation,
            ConversationRequestInterface::MAX_CONTINUATION_BYTES,
            ConversationRequestInterface::MAX_JSON_DEPTH,
            InvalidRequestException::REASON_INPUT
        );

        return $this->copyContinuation($continuation);
    }

    /**
     * Return the continuation with detached JSON data.
     *
     * @param ConversationContinuation $continuation
     * @return ConversationContinuation
     */
    public function copyContinuation(array $continuation): array
    {
        $data = $continuation['data'];

        return [
            'provider' => $continuation['provider'],
            'data' => is_array($data) ? array_map($this->json->copy(...), $data) : $this->json->copyObject($data),
        ];
    }

    /**
     * Return the complete batch with detached input objects.
     *
     * @param list<ConversationToolCall> $calls
     * @return list<ConversationToolCall>
     */
    public function copyCalls(array $calls): array
    {
        foreach ($calls as $index => $call) {
            $calls[$index]['input'] = $this->json->copyObject($call['input']);
        }

        return $calls;
    }
}
