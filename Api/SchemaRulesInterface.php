<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * The subset of JSON Schema every provider accepts, and the check of an answer against it.
 *
 * Supported: the keywords `type` (`object`, `array`, `string`, `number`, `integer`, `boolean`; one type, required
 * on every node), `properties` and `required` (on objects), `items` (on arrays, required there), `enum` (a
 * non-empty list of values of the node's scalar type), `description` (a string), and `additionalProperties`
 * only as `false` (on objects). The root is an object; nesting is at most 6 levels deep, the root being the
 * first; at most 64 properties in the whole schema; a property name is a letter or underscore followed by up to
 * 63 letters, digits or underscores. Anything else is refused.
 *
 * @api
 */
interface SchemaRulesInterface
{
    public const MAX_DEPTH = 6;
    public const MAX_PROPERTIES = 64;

    /**
     * Refuse a schema outside the supported subset
     *
     * @param array<mixed> $schema
     * @return void
     * @throws InvalidRequestException with reason `schema`
     */
    public function assertSupported(array $schema): void;

    /**
     * Whether a decoded JSON value matches a schema. A schema outside the supported subset matches nothing.
     *
     * Objects and arrays are expected as PHP arrays (JSON decoded as associative arrays). An integer matches
     * `integer` and `number`; a float matches `integer` only when it has no fraction.
     *
     * @param array<mixed> $schema
     * @param mixed $value
     * @return bool
     */
    public function matches(array $schema, mixed $value): bool;
}
