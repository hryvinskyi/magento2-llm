<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\ConversationRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class ConversationFactoriesTest extends TestCase
{
    public function testGeneratedFactoriesKeepMagentoWiringKeysAsConversationData(): void
    {
        $container = Bootstrap::getObjectManager();
        $requests = $container->get(ConversationRequestFactoryInterface::class);
        $results = $container->get(ConversationResultFactoryInterface::class);
        $usages = $container->get(UsageFactoryInterface::class);
        self::assertInstanceOf(ConversationRequestFactoryInterface::class, $requests);
        self::assertInstanceOf(ConversationResultFactoryInterface::class, $results);
        self::assertInstanceOf(UsageFactoryInterface::class, $usages);
        $usage = $usages->create(8, 3);
        $input = ['instance' => 'literal instance text', 'argument' => (object) []];
        $answer = $results->answered(
            '',
            [['id' => 'first', 'name' => 'example_tool', 'input' => $input]],
            'tool_use',
            $usage,
            'example_provider',
            'sample-model'
        );
        $request = $requests->create('Help with a draft.', [
            ['role' => 'user', 'content' => 'Read the draft.'],
            ['role' => 'assistant', 'content' => '', 'tool_calls' => $answer->getToolCalls()],
            ['role' => 'tool', 'results' => [
                ['tool_call_id' => 'first', 'name' => 'example_tool', 'content' => 'Found it.', 'is_error' => false],
            ]],
        ], [[
            'name' => 'example_tool',
            'description' => 'Read a draft.',
            'input_schema' => [
                'type' => 'object',
                'properties' => [
                    'instance' => ['type' => 'string'],
                    'argument' => ['type' => 'object', 'properties' => (object) []],
                ],
            ],
        ]], 80);

        $assistant = $request->getMessages()[1];
        self::assertSame('assistant', $assistant['role']);
        self::assertSame(
            '{"instance":"literal instance text","argument":{}}',
            json_encode($assistant['tool_calls'][0]['input'], JSON_THROW_ON_ERROR)
        );
        self::assertNull($answer->getContinuation());
        self::assertSame(0, $results->unanswered(Outcome::Off)->getUsage()->getRequests());
    }
}
