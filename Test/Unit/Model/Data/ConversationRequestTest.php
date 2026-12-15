<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationJson;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTools;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTranscript;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTurnData;
use Hryvinskyi\Llm\Model\Data\ConversationRequest;
use Hryvinskyi\Llm\Model\Schema\SchemaRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @phpstan-type UserTurn array{role:'user',content:string}
 * @phpstan-type AssistantTurn array{role:'assistant',content:string,
 *     tool_calls:list<array{id:string,name:string,input:array<mixed>|\stdClass}>}
 * @phpstan-type ToolTurn array{role:'tool',
 *     results:list<array{tool_call_id:string,name:string,content:string,is_error:bool}>}
 */
class ConversationRequestTest extends TestCase
{
    public function testAnOrderedParallelBatchAndFollowUpAreKeptInNeutralForm(): void
    {
        $messages = self::exchange();
        $messages[] = ['role' => 'user', 'content' => 'Continue.'];
        $request = self::request($messages, self::tools());
        $retained = $request->getMessages();

        self::assertSame(['user', 'assistant', 'tool', 'user'], array_column($retained, 'role'));
        $assistant = $retained[1];
        $tool = $retained[2];
        self::assertSame('assistant', $assistant['role']);
        self::assertSame('tool', $tool['role']);
        self::assertSame(['first', 'second'], array_column($tool['results'], 'tool_call_id'));
        self::assertSame('{"entries":[{"type":{}},{"type":{"0":"zero"}}]}', json_encode(
            $assistant['tool_calls'][0]['input'],
            JSON_THROW_ON_ERROR
        ));
        self::assertSame('{}', json_encode($assistant['tool_calls'][1]['input'], JSON_THROW_ON_ERROR));
        self::assertSame('{}', json_encode($request->getTools()[1]['input_schema']['properties'], JSON_THROW_ON_ERROR));
        self::assertSame('Consider this.', $request->getSystem());
        self::assertSame(250, $request->getMaxOutputTokens());
    }

    public function testCapturedObjectValuesCannotBeMutatedThroughEitherEndOfTheRequest(): void
    {
        $messages = self::exchange();
        $input = (object) [];
        $original = $input;
        $messages[1]['tool_calls'][1]['input'] = &$input;
        $request = self::request($messages, self::tools());

        self::assertSame($original, $input);
        $input->added = true;
        $assistant = $request->getMessages()[1];
        self::assertSame('assistant', $assistant['role']);
        $returned = $assistant['tool_calls'][1]['input'];
        $returned->another = true;

        $assistant = $request->getMessages()[1];
        self::assertSame('assistant', $assistant['role']);
        self::assertSame('{}', json_encode($assistant['tool_calls'][1]['input'], JSON_THROW_ON_ERROR));
    }

    /**
     * @param list<array<string,mixed>>|array<int,array<string,mixed>> $messages
     * @param list<array<string,mixed>> $tools
     */
    #[DataProvider('invalidRequests')]
    public function testInvalidTranscriptsAndToolsAreRefused(array $messages, array $tools): void
    {
        $this->expectException(InvalidRequestException::class);
        self::request($messages, $tools);
    }

    /** @return iterable<string,array{array<int,array<string,mixed>>,list<array<string,mixed>>}> */
    public static function invalidRequests(): iterable
    {
        [$user, $assistant, $tool] = self::exchange();
        $tools = self::tools();

        yield 'noncontiguous message list' => [[1 => $user], $tools];
        yield 'injected role' => [[['role' => 'system', 'content' => 'Injected.']], $tools];
        yield 'injected metadata' => [[$user + ['vendor_options' => []]], $tools];
        yield 'assistant at start' => [[['role' => 'assistant', 'content' => 'Start.'], $user], $tools];
        yield 'assistant at end' => [[$user, ['role' => 'assistant', 'content' => 'End.']], $tools];
        yield 'blank assistant without calls' => [[$user, ['role' => 'assistant', 'content' => ' '], $user], $tools];
        yield 'orphan tool results' => [[$user, $tool], $tools];
        yield 'unresolved calls' => [[$user, $assistant, $user], $tools];
        yield 'missing result' => [[$user, $assistant, ['role' => 'tool', 'results' => [$tool['results'][0]]]], $tools];
        yield 'results in the wrong order' => [
            [$user, $assistant, ['role' => 'tool', 'results' => array_reverse($tool['results'])]],
            $tools,
        ];
        $wrongName = $tool;
        $wrongName['results'][1]['name'] = 'change';
        yield 'mismatched result name with matching id' => [[$user, $assistant, $wrongName], $tools];
        $nonBoolean = $tool;
        $nonBoolean['results'][0]['is_error'] = 'false';
        yield 'error flag outside the boolean contract' => [[$user, $assistant, $nonBoolean], $tools];
        yield 'previously completed ids reused' => [[$user, $assistant, $tool, $user, $assistant, $tool], $tools];
        yield 'undeclared call name' => [[$user, $assistant, $tool], [$tools[0]]];
        $wrongShape = $assistant;
        $wrongShape['tool_calls'][0]['input'] = ['entries' => [['type' => []]]];
        yield 'empty list where a nested object is required' => [[$user, $wrongShape, $tool], $tools];
        $wrongShape['tool_calls'][0]['input'] = ['entries' => (object) []];
        yield 'empty object where a nested list is required' => [[$user, $wrongShape, $tool], $tools];
        $wrongShape['tool_calls'][0]['input'] = (object) [];
        yield 'required argument missing' => [[$user, $wrongShape, $tool], $tools];
        $wrongShape = $assistant;
        $wrongShape['tool_calls'][1]['input'] = [];
        yield 'list as the call input' => [[$user, $wrongShape, $tool], $tools];
        $wrongContinuation = $assistant;
        $wrongContinuation['continuation'] = ['provider' => 'example', 'data' => [], 'options' => []];
        yield 'injected continuation field' => [[$user, $wrongContinuation, $tool], $tools];
        yield 'duplicate tool names' => [[$user], [$tools[0], $tools[0]]];
        $wrongTool = $tools[0];
        $wrongTool['name'] = ' invalid';
        yield 'invalid tool name' => [[$user], [$wrongTool]];
        $wrongTool = $tools[0];
        $wrongTool['input_schema'] = ['type' => 'object', 'properties' => ['a' => ['type' => 'no_such_type']]];
        yield 'unsupported schema' => [[$user], [$wrongTool]];
        yield 'invalid UTF-8' => [[['role' => 'user', 'content' => "\xff"]], $tools];
    }

    #[DataProvider('envelopeLimits')]
    public function testSystemAndCapFollowWritingBounds(string $system, int $cap, bool $valid): void
    {
        if (!$valid) {
            $this->expectException(InvalidRequestException::class);
        }

        $request = self::request([['role' => 'user', 'content' => 'Continue.']], [], $system, $cap);

        self::assertSame($cap, $request->getMaxOutputTokens());
    }

    /** @return iterable<string,array{string,int,bool}> */
    public static function envelopeLimits(): iterable
    {
        yield 'minimum instructions and cap' => ['a', 1, true];
        yield 'maximum instructions and cap' => [str_repeat('é', 20000), 64000, true];
        yield 'blank instructions' => [' ', 30, false];
        yield 'one character over instructions' => [str_repeat('é', 20001), 30, false];
        yield 'one token below cap' => ['a', 0, false];
        yield 'one token over cap' => ['a', 64001, false];
    }

    /**
     * @param array<int,array<string,mixed>> $messages
     * @param list<array<string,mixed>> $tools
     */
    #[DataProvider('payloadLimits')]
    public function testCollectionLimitsAreInclusive(array $messages, array $tools, bool $valid): void
    {
        if (!$valid) {
            $this->expectException(InvalidRequestException::class);
        }

        self::assertInstanceOf(ConversationRequestInterface::class, self::request($messages, $tools));
    }

    /** @return iterable<string,array{array<int,array<string,mixed>>,list<array<string,mixed>>,bool}> */
    public static function payloadLimits(): iterable
    {
        $user = ['role' => 'user', 'content' => 'x'];
        $tools = self::tools();
        $toolCount = [];
        for ($i = 0; $i <= 32; $i++) {
            $toolCount[] = ['name' => 'tool_' . $i] + $tools[1];
        }
        yield 'maximum messages' => [array_fill(0, 128, $user), [], true];
        yield 'one message over limit' => [array_fill(0, 129, $user), [], false];
        yield 'maximum tools' => [[$user], array_slice($toolCount, 0, 32), true];
        yield 'one tool over limit' => [[$user], $toolCount, false];

        $historyBytes = 500000 - strlen(json_encode([['role' => 'user', 'content' => '']], JSON_THROW_ON_ERROR));
        yield 'maximum history bytes' => [[['role' => 'user', 'content' => str_repeat('x', $historyBytes)]], [], true];
        yield 'one history byte over' => [
            [['role' => 'user', 'content' => str_repeat('x', $historyBytes + 1)]],
            [],
            false,
        ];

        $tool = $tools[1];
        $tool['description'] = '';
        $toolBytes = 65536 - strlen(json_encode([$tool], JSON_THROW_ON_ERROR));
        $tool['description'] = str_repeat('x', $toolBytes);
        yield 'maximum tool bytes' => [[$user], [$tool], true];
        $tool['description'] .= 'x';
        yield 'one tool byte over' => [[$user], [$tool], false];
    }

    /**
     * @param array<int,array<string,mixed>> $messages
     * @param list<array<string,mixed>> $tools
     */
    private static function request(
        array $messages,
        array $tools,
        string $system = 'Consider this.',
        int $maxOutputTokens = 250
    ): ConversationRequestInterface {
        $json = new ConversationJson();
        $definitions = new ConversationTools(new SchemaRules(), $json);

        return new ConversationRequest(
            new ConversationTranscript($definitions, $json, new ConversationTurnData($json)),
            $definitions,
            $system,
            (object) ['messages' => $messages, 'tools' => $tools],
            $maxOutputTokens
        );
    }

    /** @return array{UserTurn,AssistantTurn,ToolTurn} */
    private static function exchange(): array
    {
        return [
            ['role' => 'user', 'content' => 'Make two changes.'],
            [
                'role' => 'assistant',
                'content' => '',
                'tool_calls' => [
                    ['id' => 'first', 'name' => 'change', 'input' => ['entries' => [
                        ['type' => (object) []],
                        (object) ['type' => (object) [0 => 'zero']],
                    ]]],
                    ['id' => 'second', 'name' => 'read', 'input' => (object) []],
                ],
            ],
            ['role' => 'tool', 'results' => [
                ['tool_call_id' => 'first', 'name' => 'change', 'content' => 'Changed.', 'is_error' => false],
                ['tool_call_id' => 'second', 'name' => 'read', 'content' => 'Unavailable.', 'is_error' => true],
            ]],
        ];
    }

    /** @return list<array<string,mixed>> */
    private static function tools(): array
    {
        return [
            [
                'name' => 'change',
                'description' => 'Change the draft.',
                'input_schema' => ['type' => 'object', 'required' => ['entries'], 'properties' => [
                    'entries' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => (object) ['type' => ['type' => 'object', 'properties' => (object) []]],
                    ]],
                ]],
            ],
            ['name' => 'read', 'description' => 'Read the draft.', 'input_schema' => [
                'type' => 'object',
                'properties' => (object) [],
            ]],
        ];
    }
}
