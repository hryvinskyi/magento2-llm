<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;

/**
 * A wire protocol adapter registered by code for conversation turns.
 *
 * The request includes the effective output cap. The adapter returns expected exchange failures as outcomes
 * with their usage when known. A provider continuation can carry only context consistent with the neutral turn.
 *
 * @api
 */
interface ConversationProtocolInterface
{
    /**
     * Exchange one turn over the resolved connection.
     *
     * @param ConnectionInterface $connection
     * @param ConversationRequestInterface $request
     * @return ConversationResultInterface
     */
    public function converse(
        ConnectionInterface $connection,
        ConversationRequestInterface $request
    ): ConversationResultInterface;
}
