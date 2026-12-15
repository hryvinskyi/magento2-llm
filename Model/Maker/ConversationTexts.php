<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;

/**
 * Conversation input estimation counts provider context. The journal only receives neutral turns.
 */
class ConversationTexts
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * Text volumes used to estimate input before the provider reports usage.
     *
     * @param ConversationRequestInterface $request
     * @return list<string>
     * @throws \JsonException
     */
    public function sentTexts(ConversationRequestInterface $request): array
    {
        return [
            $request->getSystem(),
            json_encode($request->getMessages(), self::JSON_FLAGS),
            json_encode($request->getTools(), self::JSON_FLAGS),
        ];
    }

    /**
     * The neutral request, excluding opaque continuation context.
     *
     * @param ConversationRequestInterface $request
     * @return string
     * @throws \JsonException
     */
    public function journalRequest(ConversationRequestInterface $request): string
    {
        $messages = $request->getMessages();
        foreach (array_keys($messages) as $index) {
            unset($messages[$index]['continuation']);
        }

        return json_encode([
            'system' => $request->getSystem(),
            'messages' => $messages,
            'tools' => $request->getTools(),
        ], self::JSON_FLAGS);
    }

    /**
     * The authoritative assistant turn as it appears in the journal.
     *
     * @param ConversationResultInterface $result
     * @return string
     * @throws \JsonException
     */
    public function journalAnswer(ConversationResultInterface $result): string
    {
        return json_encode([
            'content' => $result->getText(),
            'tool_calls' => $result->getToolCalls(),
            'stop_reason' => $result->getStopReason(),
        ], self::JSON_FLAGS);
    }
}
