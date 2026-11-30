<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingRequestFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WritingRequestTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var WritingRequestFactory
     */
    private WritingRequestFactory $requests;

    protected function setUp(): void
    {
        $this->requests = new WritingRequestFactory();
    }

    public function testAFreeTextRequestHasNoSchemaAndTheDefaultCap(): void
    {
        $request = $this->requests->create('Describe it.', 'An input.');

        self::assertSame('Describe it.', $request->getInstructions());
        self::assertSame('An input.', $request->getInput());
        self::assertNull($request->getSchema());
        self::assertSame(2000, $request->getMaxOutputTokens());
    }

    public function testASupportedSchemaIsKept(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => ['summary' => ['type' => 'string']],
            'required' => ['summary'],
            'additionalProperties' => false,
        ];

        $request = $this->requests->create('Summarise it.', '', $schema, 300);

        self::assertSame($schema, $request->getSchema());
        self::assertSame(300, $request->getMaxOutputTokens());
        self::assertSame('', $request->getInput());
    }

    public function testAnUnsupportedSchemaIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_SCHEMA,
            fn () => $this->requests->create('Summarise it.', 'Input.', ['type' => 'string'])
        );
    }

    public function testTheLimitsThemselvesAreAccepted(): void
    {
        $request = $this->requests->create(str_repeat('i', 20000), str_repeat('x', 100000), null, 64000);

        self::assertSame(64000, $request->getMaxOutputTokens());
    }

    #[DataProvider('invalidInstructions')]
    public function testInstructionsAreOneToTwentyThousandCharactersOfText(string $instructions): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_INSTRUCTIONS,
            fn () => $this->requests->create($instructions, 'Input.')
        );
    }

    #[DataProvider('invalidInputs')]
    public function testTheInputIsUtf8OfAtMostOneHundredThousandBytes(string $input): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_INPUT,
            fn () => $this->requests->create('Describe it.', $input)
        );
    }

    #[DataProvider('invalidCaps')]
    public function testTheOutputCapIsOneToSixtyFourThousandTokens(int $cap): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_MAX_OUTPUT_TOKENS,
            fn () => $this->requests->create('Describe it.', 'Input.', null, $cap)
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidInstructions(): array
    {
        return [
            'empty' => [''],
            'blank' => [' '],
            '20 001 characters' => [str_repeat('i', 20001)],
            'invalid UTF-8' => ["\xC0\xAF"],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidInputs(): array
    {
        return ['one byte too many' => [str_repeat('x', 100001)], 'invalid UTF-8' => ["\xFE"]];
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidCaps(): array
    {
        return ['zero' => [0], 'negative' => [-5], 'one too many' => [64001]];
    }
}
