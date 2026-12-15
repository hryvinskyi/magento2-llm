<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Protocol;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolPoolInterface;

/**
 * Conversation adapters contributed under their protocol codes in global DI.
 */
class ConversationProtocolPool implements ConversationProtocolPoolInterface
{
    /** @var array<string,ConversationProtocolInterface> */
    private readonly array $conversationProtocols;

    /**
     * @param array<mixed> $conversationProtocols
     * @throws InvalidDeclarationException
     */
    public function __construct(array $conversationProtocols = [])
    {
        $registered = [];
        foreach ($conversationProtocols as $key => $adapter) {
            $code = (string) $key;
            if (preg_match(ProviderInterface::CODE_PATTERN, $code) !== 1) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_PROTOCOL,
                    'A conversation adapter must be registered under a valid protocol code.'
                );
            }
            if (!$adapter instanceof ConversationProtocolInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf('Protocol "%s" must register a ConversationProtocolInterface adapter.', $code)
                );
            }
            $registered[$code] = $adapter;
        }
        $this->conversationProtocols = $registered;
    }

    /**
     * @inheritDoc
     */
    public function conversation(string $protocol): ?ConversationProtocolInterface
    {
        return $this->conversationProtocols[$protocol] ?? null;
    }
}
