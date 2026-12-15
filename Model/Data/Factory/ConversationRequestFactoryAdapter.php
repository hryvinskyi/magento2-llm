<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ConversationRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestInterfaceFactory;

/**
 * Creates requests through the generated factory.
 */
class ConversationRequestFactoryAdapter implements ConversationRequestFactoryInterface
{
    /**
     * @param ConversationRequestInterfaceFactory $requestFactory
     */
    public function __construct(private readonly ConversationRequestInterfaceFactory $requestFactory)
    {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $system,
        array $messages,
        array $tools,
        int $maxOutputTokens
    ): ConversationRequestInterface {
        return $this->requestFactory->create([
            'system' => $system,
            // The object carries data through Magento without interpreting nested keys as DI.
            'payload' => (object) ['messages' => $messages, 'tools' => $tools],
            'maxOutputTokens' => $maxOutputTokens,
        ]);
    }
}
