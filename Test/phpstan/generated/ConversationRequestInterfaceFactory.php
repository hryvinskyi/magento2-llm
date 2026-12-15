<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Declaration of the generated factory for static analysis without compiled DI.
 */
class ConversationRequestInterfaceFactory
{
    /**
     * @param array<string,mixed> $data
     * @return ConversationRequestInterface
     */
    public function create(array $data = []): ConversationRequestInterface
    {
        throw new \BadMethodCallException('Declaration for static analysis only.');
    }
}
