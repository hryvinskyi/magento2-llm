<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTools;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTranscript;
use stdClass;

/**
 * A conversation request valid by construction.
 *
 * @phpstan-import-type ConversationMessage from ConversationRequestInterface
 * @phpstan-import-type ConversationTool from ConversationRequestInterface
 */
class ConversationRequest implements ConversationRequestInterface
{
    /** @var list<ConversationMessage> */
    private readonly array $messages;

    /** @var list<ConversationTool> */
    private readonly array $tools;

    /**
     * @param ConversationTranscript $transcript
     * @param ConversationTools $toolDefinitions
     * @param string $system
     * @param stdClass $payload
     * @param int $maxOutputTokens
     */
    public function __construct(
        private readonly ConversationTranscript $transcript,
        private readonly ConversationTools $toolDefinitions,
        private readonly string $system,
        stdClass $payload,
        private readonly int $maxOutputTokens
    ) {
        if (trim($system) === '' || !mb_check_encoding($system, 'UTF-8')
            || mb_strlen($system, 'UTF-8') > self::MAX_SYSTEM_LENGTH
        ) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INSTRUCTIONS,
                sprintf('Conversation system text must be 1-%d characters of UTF-8 text.', self::MAX_SYSTEM_LENGTH)
            );
        }
        if ($maxOutputTokens < 1 || $maxOutputTokens > self::MAX_OUTPUT_TOKENS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MAX_OUTPUT_TOKENS,
                sprintf('The output cap must be 1-%d tokens.', self::MAX_OUTPUT_TOKENS)
            );
        }
        $this->tools = $toolDefinitions->normalize($payload->tools ?? null);
        $this->messages = $transcript->normalize($payload->messages ?? null, $this->tools);
    }

    /**
     * @inheritDoc
     */
    public function getSystem(): string
    {
        return $this->system;
    }

    /**
     * @inheritDoc
     */
    public function getMessages(): array
    {
        return $this->transcript->copy($this->messages);
    }

    /**
     * @inheritDoc
     */
    public function getTools(): array
    {
        return $this->toolDefinitions->copy($this->tools);
    }

    /**
     * @inheritDoc
     */
    public function getMaxOutputTokens(): int
    {
        return $this->maxOutputTokens;
    }
}
