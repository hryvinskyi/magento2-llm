<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Schema;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Schema\SchemaRules;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SchemaRulesTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var SchemaRules
     */
    private SchemaRules $rules;

    protected function setUp(): void
    {
        $this->rules = new SchemaRules();
    }

    /**
     * @param array<string, mixed> $schema
     */
    #[DataProvider('supportedSchemas')]
    public function testASchemaInsideTheSubsetIsSupported(array $schema): void
    {
        $this->rules->assertSupported($schema);

        $this->addToAssertionCount(1);
    }

    /**
     * @param array<mixed> $schema
     */
    #[DataProvider('unsupportedSchemas')]
    public function testASchemaOutsideTheSubsetIsRefused(array $schema): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_SCHEMA,
            fn () => $this->rules->assertSupported($schema)
        );
    }

    /**
     * @param array<mixed> $schema
     */
    #[DataProvider('unsupportedSchemas')]
    public function testASchemaOutsideTheSubsetMatchesNothing(array $schema): void
    {
        self::assertFalse($this->rules->matches($schema, []));
    }

    public function testRequiredKeysMustBePresent(): void
    {
        $schema = $this->object(['name' => ['type' => 'string'], 'note' => ['type' => 'string']], ['name']);

        self::assertTrue($this->rules->matches($schema, ['name' => 'a']));
        self::assertTrue($this->rules->matches($schema, ['name' => 'a', 'note' => 'b']));
        self::assertFalse($this->rules->matches($schema, ['note' => 'b']));
    }

    public function testUnexpectedKeysAreRefusedOnlyUnderAdditionalPropertiesFalse(): void
    {
        $open = $this->object(['name' => ['type' => 'string']]);
        $closed = $open + ['additionalProperties' => false];

        self::assertTrue($this->rules->matches($open, ['name' => 'a', 'extra' => 1]));
        self::assertFalse($this->rules->matches($closed, ['name' => 'a', 'extra' => 1]));
        self::assertTrue($this->rules->matches($closed, ['name' => 'a']));
    }

    /**
     * @param string $type
     * @param mixed $value
     * @param bool $expected
     */
    #[DataProvider('scalarValues')]
    public function testScalarTypesMatchTheTypeOfTheDecodedValue(string $type, mixed $value, bool $expected): void
    {
        self::assertSame($expected, $this->rules->matches($this->object(['value' => ['type' => $type]]), [
            'value' => $value,
        ]));
    }

    public function testAnEnumAllowsOnlyItsValues(): void
    {
        $schema = $this->object([
            'category' => ['type' => 'string', 'enum' => ['first', 'second']],
            'level' => ['type' => 'integer', 'enum' => [1, 2]],
        ]);

        self::assertTrue($this->rules->matches($schema, ['category' => 'first', 'level' => 2]));
        self::assertTrue($this->rules->matches($schema, ['level' => 2.0]));
        self::assertFalse($this->rules->matches($schema, ['category' => 'third']));
        self::assertFalse($this->rules->matches($schema, ['level' => 3]));
    }

    public function testArraysOfObjectsAreCheckedItemByItem(): void
    {
        $schema = $this->object([
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => ['name' => ['type' => 'string']],
                    'required' => ['name'],
                    'additionalProperties' => false,
                ],
            ],
        ], ['items']);

        self::assertTrue($this->rules->matches($schema, ['items' => []]));
        self::assertTrue($this->rules->matches($schema, ['items' => [['name' => 'a'], ['name' => 'b']]]));
        self::assertFalse($this->rules->matches($schema, ['items' => [['name' => 'a'], ['other' => 'b']]]));
        self::assertFalse($this->rules->matches($schema, ['items' => [['name' => 'a'], 'b']]));
        self::assertFalse($this->rules->matches($schema, ['items' => ['first' => ['name' => 'a']]]));
    }

    public function testAnObjectIsNotAList(): void
    {
        $schema = $this->object(['name' => ['type' => 'string']]);

        self::assertTrue($this->rules->matches($schema, []));
        self::assertFalse($this->rules->matches($schema, ['a', 'b']));
        self::assertFalse($this->rules->matches($schema, 'a string'));
    }

    public function testNestingAtTheDepthLimitIsSupportedAndChecked(): void
    {
        $schema = $this->nested(6);

        $this->rules->assertSupported($schema);

        self::assertTrue($this->rules->matches($schema, $this->nestedValue('end')));
        self::assertFalse($this->rules->matches($schema, $this->nestedValue(5)));
    }

    public function testNestingBeyondTheDepthLimitIsRefused(): void
    {
        $schema = $this->nested(7);

        self::assertRequestRefused(
            InvalidRequestException::REASON_SCHEMA,
            fn () => $this->rules->assertSupported($schema)
        );
    }

    public function testSixtyFourPropertiesAreSupportedAndSixtyFiveAreNot(): void
    {
        $this->rules->assertSupported($this->object($this->strings(64)));

        self::assertRequestRefused(
            InvalidRequestException::REASON_SCHEMA,
            fn () => $this->rules->assertSupported($this->object($this->strings(65)))
        );
    }

    public function testThePropertyLimitCountsEveryLevel(): void
    {
        $schema = $this->object($this->strings(40) + ['inner' => $this->object($this->strings(24))]);

        self::assertRequestRefused(
            InvalidRequestException::REASON_SCHEMA,
            fn () => $this->rules->assertSupported($schema)
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function supportedSchemas(): array
    {
        return [
            'an empty object' => [['type' => 'object']],
            'every keyword' => [[
                'type' => 'object',
                'description' => 'A sample.',
                'properties' => [
                    'name' => ['type' => 'string', 'description' => 'The name.'],
                    'score' => ['type' => 'number'],
                    'count' => ['type' => 'integer', 'enum' => [1, 2, 3]],
                    'flag' => ['type' => 'boolean'],
                    'tags' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ['a', 'b']]],
                ],
                'required' => ['name', 'score'],
                'additionalProperties' => false,
            ]],
        ];
    }

    /**
     * @return array<string, array{0: array<mixed>}>
     */
    public static function unsupportedSchemas(): array
    {
        $string = ['type' => 'string'];

        return [
            'a root that is not an object' => [['type' => 'array', 'items' => $string]],
            'a root without a type' => [['properties' => []]],
            'an unknown keyword' => [['type' => 'object', 'pattern' => '^a']],
            'a reference' => [['type' => 'object', 'properties' => ['a' => ['$ref' => '#/defs/a']]]],
            'a list of types' => [['type' => 'object', 'properties' => ['a' => ['type' => ['string', 'null']]]]],
            'the null type' => [['type' => 'object', 'properties' => ['a' => ['type' => 'null']]]],
            'additionalProperties as true' => [['type' => 'object', 'additionalProperties' => true]],
            'additionalProperties as a schema' => [['type' => 'object', 'additionalProperties' => $string]],
            'required naming an undeclared property' => [['type' => 'object', 'required' => ['a']]],
            'required twice' => [['type' => 'object', 'properties' => ['a' => $string], 'required' => ['a', 'a']]],
            'required that is not a list' => [
                ['type' => 'object', 'properties' => ['a' => $string], 'required' => 'a'],
            ],
            'properties as a list' => [['type' => 'object', 'properties' => [$string]]],
            'a property name with a space' => [['type' => 'object', 'properties' => ['a b' => $string]]],
            'an array without items' => [['type' => 'object', 'properties' => ['a' => ['type' => 'array']]]],
            'items on a string' => [['type' => 'object', 'properties' => ['a' => ['items' => $string] + $string]]],
            'properties on a string' => [['type' => 'object', 'properties' => ['a' => ['properties' => []] + $string]]],
            'an enum on an object' => [['type' => 'object', 'enum' => [[]]]],
            'an empty enum' => [['type' => 'object', 'properties' => ['a' => ['enum' => []] + $string]]],
            'an enum of another type' => [['type' => 'object', 'properties' => ['a' => ['enum' => [1]] + $string]]],
            'a description that is not a string' => [['type' => 'object', 'description' => 5]],
            'a node that is a list' => [['type' => 'object', 'properties' => ['a' => ['string']]]],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: mixed, 2: bool}>
     */
    public static function scalarValues(): array
    {
        return [
            'a string as string' => ['string', 'text', true],
            'a number as string' => ['string', 5, false],
            'an integer as integer' => ['integer', 5, true],
            'a whole float as integer' => ['integer', 5.0, true],
            'a fraction as integer' => ['integer', 5.5, false],
            'a numeric string as integer' => ['integer', '5', false],
            'an integer as number' => ['number', 5, true],
            'a fraction as number' => ['number', 5.5, true],
            'a boolean as number' => ['number', true, false],
            'a boolean as boolean' => ['boolean', false, true],
            'a number as boolean' => ['boolean', 0, false],
            'null as string' => ['string', null, false],
        ];
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string> $required
     * @return array<string, mixed>
     */
    private function object(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $schema['required'] = $required;
        }

        return $schema;
    }

    /**
     * An object schema `levels` deep: each level holds `next`, the deepest holds the string `leaf`
     *
     * @param int $levels
     * @return array<string, mixed>
     */
    private function nested(int $levels): array
    {
        $schema = $this->object(['leaf' => ['type' => 'string']], ['leaf']);
        for ($level = $levels - 1; $level > 1; $level--) {
            $schema = $this->object(['next' => $schema], ['next']);
        }

        return $schema;
    }

    /**
     * A value for the six-level schema: four `next` levels, then the leaf
     *
     * @param mixed $leaf
     * @return array<string, mixed>
     */
    private function nestedValue(mixed $leaf): array
    {
        $value = ['leaf' => $leaf];
        for ($level = 0; $level < 4; $level++) {
            $value = ['next' => $value];
        }

        return $value;
    }

    /**
     * @param int $count
     * @return array<string, array{type: string}>
     */
    private function strings(int $count): array
    {
        $properties = [];
        for ($i = 0; $i < $count; $i++) {
            $properties['field_' . $i] = ['type' => 'string'];
        }

        return $properties;
    }
}
