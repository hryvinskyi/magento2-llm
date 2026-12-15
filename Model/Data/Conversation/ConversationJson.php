<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Conversation;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use JsonException;
use stdClass;

/**
 * Bounded JSON values, detached from their caller's object references.
 */
class ConversationJson
{
    /**
     * Validate the JSON types and encoded size.
     *
     * @param mixed $value
     * @param int $maxBytes
     * @param positive-int $maxDepth
     * @param string $reason
     * @return void
     */
    public function assertBounded(mixed $value, int $maxBytes, int $maxDepth, string $reason): void
    {
        $this->assertTypes($value, $maxDepth);
        $this->assertSize($value, $maxBytes, $maxDepth, $reason);
    }

    /**
     * Require an encodable JSON value within the byte and depth budgets.
     *
     * @param mixed $value
     * @param int $maxBytes
     * @param positive-int $maxDepth
     * @param string $reason
     * @return void
     */
    public function assertSize(mixed $value, int $maxBytes, int $maxDepth, string $reason): void
    {
        try {
            $encoded = json_encode(
                $value,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
                $maxDepth
            );
        } catch (JsonException $exception) {
            throw new InvalidRequestException($reason, 'Conversation data must be valid UTF-8 JSON.', $exception);
        }
        if (strlen($encoded) > $maxBytes) {
            throw new InvalidRequestException($reason, sprintf('Conversation data exceeds %d JSON bytes.', $maxBytes));
        }
    }

    /**
     * Check that the input uses plain JSON data within the depth budget.
     *
     * @param mixed $value
     * @param int $remainingDepth
     * @return void
     */
    private function assertTypes(mixed $value, int $remainingDepth): void
    {
        if ($value === null || is_scalar($value)) {
            return;
        }
        if ($remainingDepth < 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'Conversation data exceeds the JSON depth limit.'
            );
        }
        if (!is_array($value) && (!$value instanceof stdClass || $value::class !== stdClass::class)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'Conversation data must use JSON scalars, arrays and objects.'
            );
        }
        $members = $value instanceof stdClass ? get_object_vars($value) : $value;
        foreach ($members as $member) {
            $this->assertTypes($member, $remainingDepth - 1);
        }
    }

    /**
     * Copy a validated JSON object without retaining mutable references.
     *
     * @param stdClass $value
     * @return stdClass
     */
    public function copyObject(stdClass $value): stdClass
    {
        return (object) array_map($this->copy(...), (array) $value);
    }

    /**
     * Copy a validated JSON value, retaining lists and objects.
     *
     * @param mixed $value
     * @return mixed
     */
    public function copy(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return $this->copyObject($value);
        }
        if (is_array($value)) {
            return array_map($this->copy(...), $value);
        }

        return $value;
    }

    /**
     * Extract the allowed fields and require each mandatory field.
     *
     * @param mixed $value
     * @param list<string> $required
     * @param list<string> $optional
     * @return array<string,mixed>
     */
    public function record(mixed $value, array $required, array $optional = []): array
    {
        if ($value instanceof stdClass) {
            $value = (array) $value;
        }
        if (!is_array($value) || array_diff($required, array_keys($value)) !== []
            || array_diff(array_keys($value), [...$required, ...$optional]) !== []
        ) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                'A conversation record has missing or unexpected fields.'
            );
        }

        $record = [];
        foreach ([...$required, ...$optional] as $name) {
            if (array_key_exists($name, $value)) {
                $record[$name] = $value[$name];
            }
        }

        return $record;
    }

    /**
     * Require a list within the entry budget.
     *
     * @param mixed $value
     * @param int $maximum
     * @return list<mixed>
     */
    public function boundedList(mixed $value, int $maximum): array
    {
        if (!is_array($value) || !array_is_list($value) || count($value) > $maximum) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                sprintf('Conversation data must be a list of at most %d entries.', $maximum)
            );
        }

        return $value;
    }

    /**
     * Normalize PHP maps to JSON objects while retaining lists.
     *
     * @param mixed $value
     * @return mixed
     */
    public function objects(mixed $value): mixed
    {
        if ($value instanceof stdClass || (is_array($value) && !array_is_list($value))) {
            return (object) array_map($this->objects(...), (array) $value);
        }
        if (is_array($value)) {
            return array_map($this->objects(...), $value);
        }

        return $value;
    }
}
