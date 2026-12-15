<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\ConversationInterface;
use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;

/**
 * Sends one turn on behalf of a registered conversation feature.
 */
class Conversation implements ConversationInterface
{
    /**
     * @param CallFlow $flow
     * @param AbilityCallInterface<ConversationRequestInterface,ConversationResultInterface> $conversation
     */
    public function __construct(
        private readonly CallFlow $flow,
        private readonly AbilityCallInterface $conversation
    ) {
    }

    /**
     * @inheritDoc
     */
    public function converse(
        string $featureKey,
        ConversationRequestInterface $request,
        ?CallContextInterface $context = null
    ): ConversationResultInterface {
        return $this->flow->run($featureKey, $request, $this->conversation, $context);
    }
}
