<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * Registered conversation adapters by protocol code.
 *
 * @api
 */
interface ConversationProtocolPoolInterface
{
    /**
     * The adapter for a protocol that supports conversations.
     *
     * @param string $protocol
     * @return ConversationProtocolInterface|null
     */
    public function conversation(string $protocol): ?ConversationProtocolInterface;
}
