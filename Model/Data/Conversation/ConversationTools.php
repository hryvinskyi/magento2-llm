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
use Hryvinskyi\Llm\Api\SchemaRulesInterface;
use stdClass;

/**
 * Tool declarations and the schema check applied to every call.
 *
 * @phpstan-import-type ConversationTool from ConversationRequestInterface
 * @phpstan-import-type ConversationToolCall from ConversationRequestInterface
 */
class ConversationTools
{
    /**
     * @param SchemaRulesInterface $schemaRules
     * @param ConversationJson $json
     */
    public function __construct(
        private readonly SchemaRulesInterface $schemaRules,
        private readonly ConversationJson $json
    ) {
    }

    /**
     * Validate tool definitions and restore empty wire objects.
     *
     * @param mixed $tools
     * @return list<ConversationTool>
     */
    public function normalize(mixed $tools): array
    {
        $entries = $this->json->boundedList($tools, ConversationRequestInterface::MAX_TOOLS);
        $this->json->assertBounded(
            $entries,
            ConversationRequestInterface::MAX_TOOLS_BYTES,
            ConversationRequestInterface::MAX_JSON_DEPTH,
            InvalidRequestException::REASON_SCHEMA
        );
        $declared = [];
        $seen = [];
        foreach ($entries as $entry) {
            $record = $this->json->record($entry, ['name', 'description', 'input_schema']);
            $name = $record['name'];
            $description = $record['description'];
            if (!is_string($name) || preg_match(ConversationRequestInterface::TOOL_NAME_PATTERN, $name) !== 1
                || !is_string($description) || trim($description) === '' || isset($seen[$name])
            ) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_SCHEMA,
                    'Each tool declaration needs a unique name and a description.'
                );
            }
            $schema = $this->schemaNode($record['input_schema'], false);
            $this->schemaRules->assertSupported($schema);
            $declared[] = [
                'name' => $name,
                'description' => $description,
                'input_schema' => $this->schemaNode($schema, true),
            ];
            $seen[$name] = true;
        }

        return $this->copy($declared);
    }

    /**
     * Return the declarations with their JSON objects detached.
     *
     * @param list<ConversationTool> $tools
     * @return list<ConversationTool>
     */
    public function copy(array $tools): array
    {
        foreach ($tools as $index => $tool) {
            $tools[$index]['input_schema'] = array_map($this->json->copy(...), $tool['input_schema']);
        }

        return $tools;
    }

    /**
     * Check calls against the definitions used for that turn.
     *
     * @param list<ConversationToolCall> $calls
     * @param list<ConversationTool> $tools
     * @return void
     * @throws InvalidRequestException
     */
    public function assertCallsFit(array $calls, array $tools): void
    {
        $schemas = array_column($tools, 'input_schema', 'name');
        foreach ($calls as $call) {
            $schema = $schemas[$call['name']] ?? null;
            if ($schema === null) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_INPUT,
                    'A call names an unknown tool.'
                );
            }
            $schema = $this->schemaNode($schema, false);
            if (!$this->schemaRules->matches($schema, $this->schemaValue($schema, $call['input']))) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_INPUT,
                    'A tool call input does not match the declared schema.'
                );
            }
        }
    }

    /**
     * SchemaRules uses arrays for schema maps. A wire schema keeps empty property maps as objects.
     *
     * @param mixed $value
     * @param bool $wire
     * @return array<string,mixed>
     */
    private function schemaNode(mixed $value, bool $wire): array
    {
        $node = $this->map($value);
        if (array_key_exists('properties', $node)) {
            $properties = array_map(fn (mixed $child): array => $this->schemaNode($child, $wire), $this->map(
                $node['properties']
            ));
            $node['properties'] = $wire && $properties === [] ? (object) [] : $properties;
        }
        if (array_key_exists('items', $node)) {
            $node['items'] = $this->schemaNode($node['items'], $wire);
        }
        if (array_key_exists('required', $node) && !is_array($node['required'])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_SCHEMA,
                'Required fields must be a list.'
            );
        }

        return $node;
    }

    /**
     * Read a schema map with string keys.
     *
     * @param mixed $value
     * @return array<string,mixed>
     */
    private function map(mixed $value): array
    {
        if ($value instanceof stdClass) {
            $value = (array) $value;
        }
        if (!is_array($value)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_SCHEMA,
                'A schema map must be an object.'
            );
        }
        $map = [];
        foreach ($value as $key => $member) {
            if (!is_string($key)) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_SCHEMA,
                    'A schema map must use string keys.'
                );
            }
            $map[$key] = $member;
        }

        return $map;
    }

    /**
     * Check object and list shapes before translating objects to the arrays expected by SchemaRules.
     *
     * @param array<mixed> $schema
     * @param mixed $value
     * @return mixed
     */
    private function schemaValue(array $schema, mixed $value): mixed
    {
        $type = $schema['type'] ?? null;
        if ($type === 'object' && $value instanceof stdClass) {
            return $this->schemaObject($schema, $value);
        }
        $items = $schema['items'] ?? null;
        if ($type === 'array' && is_array($value) && is_array($items)) {
            return array_map(fn (mixed $item): mixed => $this->schemaValue($items, $item), $value);
        }
        if ($type === 'object' || $type === 'array') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'A tool call object or list does not match its declared shape.'
            );
        }

        return $value;
    }

    /**
     * Project object members into the schema checker after preserving their JSON types.
     *
     * @param array<mixed> $schema
     * @param stdClass $value
     * @return array<mixed>
     */
    private function schemaObject(array $schema, stdClass $value): array
    {
        $object = [];
        $properties = $schema['properties'] ?? [];
        $closed = ($schema['additionalProperties'] ?? null) === false;
        foreach ((array) $value as $name => $member) {
            $child = is_array($properties) ? ($properties[$name] ?? null) : null;
            if (is_array($child)) {
                $object[$name] = $this->schemaValue($child, $member);
            }
            if ($child === null && $closed) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_INPUT,
                    'A tool call contains a property its schema does not allow.'
                );
            }
        }

        return $object;
    }
}
