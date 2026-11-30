<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Schema;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\SchemaRulesInterface;

/**
 * The JSON Schema subset every provider accepts, and the check of a decoded answer against it.
 *
 * JSON Schema's own types are a closed set, so each is checked here directly: an object and an array by their
 * members, the four scalar types by the PHP type a decoded value has.
 */
class SchemaRules implements SchemaRulesInterface
{
    private const KEYWORDS = ['type', 'properties', 'required', 'items', 'enum', 'description', 'additionalProperties'];
    private const TYPES = ['object', 'array', 'string', 'number', 'integer', 'boolean'];
    private const OBJECT_KEYWORDS = ['properties', 'required', 'additionalProperties'];
    private const PROPERTY_NAME_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]{0,63}$/D';

    /**
     * @inheritDoc
     */
    public function assertSupported(array $schema): void
    {
        $problem = $this->problemOfSchema($schema);
        if ($problem !== null) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_SCHEMA,
                'The schema is outside the supported subset: ' . $problem
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function matches(array $schema, mixed $value): bool
    {
        return $this->problemOfSchema($schema) === null && $this->nodeMatches($schema, $value);
    }

    /**
     * The first reason the schema is unsupported; null when it is supported
     *
     * @param array<mixed> $schema
     * @return string|null
     */
    private function problemOfSchema(array $schema): ?string
    {
        if (($schema['type'] ?? null) !== 'object') {
            return 'the root must be an object.';
        }
        $properties = 0;

        return $this->problemOfNode($schema, 1, '$', $properties);
    }

    /**
     * The first reason a schema node is unsupported; null when it is supported
     *
     * @param mixed $node
     * @param int $depth 1 for the root
     * @param string $path where the node is, for the message
     * @param int $properties properties counted so far in the whole schema
     * @return string|null
     */
    private function problemOfNode(mixed $node, int $depth, string $path, int &$properties): ?string
    {
        if (!is_array($node) || ($node !== [] && array_is_list($node))) {
            return sprintf('%s is not a schema object.', $path);
        }
        $unknown = array_diff(array_map('strval', array_keys($node)), self::KEYWORDS);
        if ($unknown !== []) {
            return sprintf('%s uses unsupported keywords: %s.', $path, implode(', ', $unknown));
        }
        $type = $node['type'] ?? null;
        if (!is_string($type) || !in_array($type, self::TYPES, true)) {
            return sprintf('%s needs one type of: %s.', $path, implode(', ', self::TYPES));
        }
        if (array_key_exists('description', $node) && !is_string($node['description'])) {
            return sprintf('%s has a description that is not a string.', $path);
        }
        if ($type !== 'object' && array_intersect(array_keys($node), self::OBJECT_KEYWORDS) !== []) {
            return sprintf('%s uses object keywords on a %s.', $path, $type);
        }
        if ($type !== 'array' && array_key_exists('items', $node)) {
            return sprintf('%s uses items on a %s.', $path, $type);
        }
        if (array_key_exists('enum', $node)) {
            $problem = $this->problemOfEnum($node['enum'], $type, $path);
            if ($problem !== null) {
                return $problem;
            }
        }
        if ($type === 'object') {
            return $this->problemOfObject($node, $depth, $path, $properties);
        }
        if ($type === 'array') {
            if (!array_key_exists('items', $node)) {
                return sprintf('%s is an array without items.', $path);
            }

            return $this->problemOfChild($node['items'], $depth, $path . '[]', $properties);
        }

        return null;
    }

    /**
     * The first reason an object node's members are unsupported; null when they are supported
     *
     * @param array<mixed> $node
     * @param int $depth
     * @param string $path
     * @param int $properties
     * @return string|null
     */
    private function problemOfObject(array $node, int $depth, string $path, int &$properties): ?string
    {
        if (array_key_exists('additionalProperties', $node) && $node['additionalProperties'] !== false) {
            return sprintf('%s allows additionalProperties only as false.', $path);
        }
        $declared = $node['properties'] ?? [];
        if (!is_array($declared) || ($declared !== [] && array_is_list($declared))) {
            return sprintf('%s has properties that are not a map of name to schema.', $path);
        }
        $properties += count($declared);
        if ($properties > self::MAX_PROPERTIES) {
            return sprintf('the schema declares more than %d properties.', self::MAX_PROPERTIES);
        }
        foreach ($declared as $name => $child) {
            if (!is_string($name) || preg_match(self::PROPERTY_NAME_PATTERN, $name) !== 1) {
                return sprintf('%s has a property name outside %s.', $path, self::PROPERTY_NAME_PATTERN);
            }
            $problem = $this->problemOfChild($child, $depth, $path . '.' . $name, $properties);
            if ($problem !== null) {
                return $problem;
            }
        }
        $required = $node['required'] ?? [];
        if (!is_array($required) || !array_is_list($required)) {
            return sprintf('%s has required that is not a list.', $path);
        }
        foreach ($required as $name) {
            if (!is_string($name) || !array_key_exists($name, $declared)) {
                return sprintf('%s requires a property it does not declare.', $path);
            }
        }
        if (count(array_unique($required)) !== count($required)) {
            return sprintf('%s requires a property twice.', $path);
        }

        return null;
    }

    /**
     * The first reason a nested node is unsupported, the depth limit included
     *
     * @param mixed $child
     * @param int $parentDepth
     * @param string $path
     * @param int $properties
     * @return string|null
     */
    private function problemOfChild(mixed $child, int $parentDepth, string $path, int &$properties): ?string
    {
        if ($parentDepth + 1 > self::MAX_DEPTH) {
            return sprintf('%s nests deeper than %d levels.', $path, self::MAX_DEPTH);
        }

        return $this->problemOfNode($child, $parentDepth + 1, $path, $properties);
    }

    /**
     * The first reason an enum is unsupported: it must be a non-empty list of values of a scalar node's type
     *
     * @param mixed $enum
     * @param string $type
     * @param string $path
     * @return string|null
     */
    private function problemOfEnum(mixed $enum, string $type, string $path): ?string
    {
        if ($type === 'object' || $type === 'array') {
            return sprintf('%s uses enum on a %s.', $path, $type);
        }
        if (!is_array($enum) || $enum === [] || !array_is_list($enum)) {
            return sprintf('%s needs enum as a non-empty list.', $path);
        }
        foreach ($enum as $allowed) {
            if (!$this->scalarMatches($type, $allowed)) {
                return sprintf('%s has an enum value that is not a %s.', $path, $type);
            }
        }

        return null;
    }

    /**
     * Whether a value matches a node of a supported schema
     *
     * @param array<mixed> $node
     * @param mixed $value
     * @return bool
     */
    private function nodeMatches(array $node, mixed $value): bool
    {
        $type = $node['type'] ?? null;
        if (!is_string($type)) {
            return false;
        }
        if (array_key_exists('enum', $node) && !$this->inEnum($node['enum'], $value)) {
            return false;
        }
        if ($type === 'object') {
            return $this->objectMatches($node, $value);
        }
        if ($type === 'array') {
            $items = $node['items'] ?? null;

            return is_array($value)
                && array_is_list($value)
                && is_array($items)
                && array_filter($value, fn (mixed $item): bool => !$this->nodeMatches($items, $item)) === [];
        }

        return $this->scalarMatches($type, $value);
    }

    /**
     * Whether a decoded value is an object whose members match an object node
     *
     * @param array<mixed> $node
     * @param mixed $value
     * @return bool
     */
    private function objectMatches(array $node, mixed $value): bool
    {
        if (!is_array($value) || ($value !== [] && array_is_list($value))) {
            return false;
        }
        $declared = is_array($node['properties'] ?? null) ? $node['properties'] : [];
        $required = is_array($node['required'] ?? null) ? $node['required'] : [];
        foreach ($required as $name) {
            if (!is_string($name) || !array_key_exists($name, $value)) {
                return false;
            }
        }
        $closed = ($node['additionalProperties'] ?? null) === false;
        foreach ($value as $name => $member) {
            $child = is_string($name) ? ($declared[$name] ?? null) : null;
            if ($child === null) {
                if ($closed) {
                    return false;
                }
                continue;
            }
            if (!is_array($child) || !$this->nodeMatches($child, $member)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a decoded value has one of the four scalar types
     *
     * @param string $type
     * @param mixed $value
     * @return bool
     */
    private function scalarMatches(string $type, mixed $value): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'boolean' => is_bool($value),
            'integer' => is_int($value) || (is_float($value) && is_finite($value) && floor($value) === $value),
            'number' => is_int($value) || (is_float($value) && is_finite($value)),
            default => false,
        };
    }

    /**
     * Whether a value is one of an enum's values; an integer and a float of the same value are the same number
     *
     * @param mixed $enum
     * @param mixed $value
     * @return bool
     */
    private function inEnum(mixed $enum, mixed $value): bool
    {
        if (!is_array($enum)) {
            return false;
        }
        foreach ($enum as $allowed) {
            if ($allowed === $value) {
                return true;
            }
            if ((is_int($allowed) || is_float($allowed))
                && (is_int($value) || is_float($value))
                && (float) $allowed === (float) $value
            ) {
                return true;
            }
        }

        return false;
    }
}
