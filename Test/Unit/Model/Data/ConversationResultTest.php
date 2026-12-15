<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationJson;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTurnData;
use Hryvinskyi\Llm\Model\Data\ConversationResult;
use Hryvinskyi\Llm\Model\Data\Usage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConversationResultTest extends TestCase
{
    /**
     * @param list<array<string,mixed>> $calls
     */
    #[DataProvider('answers')]
    public function testAnswersKeepTheNormalizedStopReasonAndUsage(string $text, array $calls, string $stop): void
    {
        $result = self::answer($text, $calls, $stop);

        self::assertSame($text, $result->getText());
        self::assertSame(array_column($calls, 'id'), array_column($result->getToolCalls(), 'id'));
        self::assertSame($stop, $result->getStopReason());
        self::assertSame(11, $result->getUsage()->getInputTokens());
        self::assertSame(5, $result->getUsage()->getOutputTokens());
    }

    /** @return iterable<string,array{string,list<array<string,mixed>>,string}> */
    public static function answers(): iterable
    {
        yield 'final text' => ['Done.', [], 'end_turn'];
        yield 'text at the output limit' => ['An incomplete paragraph', [], 'max_tokens'];
        yield 'calls only' => ['', [self::call()], 'tool_use'];
        yield 'text and calls' => ['I will check.', [self::call()], 'tool_use'];
    }

    /**
     * @param list<array<string,mixed>> $calls
     */
    #[DataProvider('invalidAnswers')]
    public function testIncompleteOrInvalidAnswersYieldNoAction(string $text, array $calls, string $stop): void
    {
        $this->expectException(InvalidRequestException::class);
        self::answer($text, $calls, $stop);
    }

    /** @return iterable<string,array{string,list<array<string,mixed>>,string}> */
    public static function invalidAnswers(): iterable
    {
        yield 'blank successful output' => [" \n", [], 'end_turn'];
        yield 'blank output at the cap' => ['', [], 'max_tokens'];
        yield 'tool stop without calls' => ['Something', [], 'tool_use'];
        yield 'tool call after a final answer' => ['Something', [self::call()], 'end_turn'];
        yield 'truncated tool batch' => ['Something', [self::call()], 'max_tokens'];
        yield 'unknown stop' => ['Something', [], 'unknown'];
        yield 'duplicate call IDs in the batch' => ['', [self::call(), self::call()], 'tool_use'];
        yield 'invalid call id' => ['', [self::call('invalid id')], 'tool_use'];
        yield 'blank call id' => ['', [self::call('')], 'tool_use'];
        $call = self::call();
        $call['wire'] = ['role' => 'assistant'];
        yield 'unexpected field in a call' => ['', [$call], 'tool_use'];
    }

    public function testAnUnansweredResultPreservesReportedUsageWithoutAnAction(): void
    {
        $json = new ConversationJson();
        $result = new ConversationResult(
            $json,
            new ConversationTurnData($json),
            Outcome::Malformed,
            new Usage(11, 5),
            provider: 'example'
        );

        self::assertSame(11, $result->getUsage()->getInputTokens());
        self::assertSame('', $result->getText());
        self::assertSame('', $result->getStopReason());
        self::assertSame([], $result->getToolCalls());
        self::assertNull($result->getContinuation());
    }

    public function testAnUnansweredResultCannotBeConstructedWithActionableCalls(): void
    {
        $this->expectException(InvalidRequestException::class);
        $json = new ConversationJson();
        new ConversationResult(
            $json,
            new ConversationTurnData($json),
            Outcome::Malformed,
            new Usage(11, 5),
            answer: (object) ['toolCalls' => [self::call()], 'continuation' => null]
        );
    }

    public function testAnAnsweredContinuationBelongsToTheProviderThatAnswered(): void
    {
        $this->expectException(InvalidRequestException::class);
        self::answer('Done.', [], 'end_turn', ['provider' => 'foreign', 'data' => []]);
    }

    /**
     * @param array{provider:string,data:array<mixed>} $continuation
     */
    #[DataProvider('continuationLimits')]
    public function testContinuationByteAndDepthBudgetsAreInclusive(array $continuation, bool $valid): void
    {
        if (!$valid) {
            $this->expectException(InvalidRequestException::class);
        }

        $result = self::answer('Done.', [], 'end_turn', $continuation);

        self::assertSame($continuation, $result->getContinuation());
    }

    /** @return iterable<string,array{array{provider:string,data:array<mixed>},bool}> */
    public static function continuationLimits(): iterable
    {
        $continuation = ['provider' => 'example', 'data' => ['signature' => '']];
        $bytes = 65536 - strlen(json_encode($continuation, JSON_THROW_ON_ERROR));
        $continuation['data']['signature'] = str_repeat('x', $bytes);
        yield 'maximum continuation bytes' => [$continuation, true];
        $continuation['data']['signature'] .= 'x';
        yield 'one continuation byte over' => [$continuation, false];

        $nested = [];
        for ($i = 1; $i < 22; $i++) {
            $nested = [$nested];
        }
        yield 'maximum JSON depth' => [['provider' => 'example', 'data' => [$nested]], true];
        yield 'one JSON level over' => [['provider' => 'example', 'data' => [[$nested]]], false];
    }

    public function testACallBatchMayFillItsLimit(): void
    {
        $calls = [];
        for ($i = 1; $i <= 24; $i++) {
            $calls[] = self::call('call_' . $i);
        }

        self::assertCount(24, self::answer('', $calls, 'tool_use')->getToolCalls());

        $this->expectException(InvalidRequestException::class);
        self::answer('', [...$calls, self::call('call_25')], 'tool_use');
    }

    /**
     * @param list<array<string,mixed>> $calls
     * @param array{provider:string,data:array<mixed>}|null $continuation
     */
    private static function answer(
        string $text,
        array $calls,
        string $stop,
        ?array $continuation = null
    ): ConversationResult {
        $json = new ConversationJson();

        return new ConversationResult(
            $json,
            new ConversationTurnData($json),
            Outcome::Answered,
            new Usage(11, 5),
            $text,
            $stop,
            'example',
            'sample-model',
            answer: (object) ['toolCalls' => $calls, 'continuation' => $continuation]
        );
    }

    /** @return array{id:string,name:string,input:\stdClass} */
    private static function call(string $id = 'first'): array
    {
        return ['id' => $id, 'name' => 'read', 'input' => (object) []];
    }
}
