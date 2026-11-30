<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\CallContextFactoryInterface;
use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Model\Call\CallContext;

/**
 * Builds real call contexts without the object manager
 */
class CallContextFactory implements CallContextFactoryInterface
{
    public function create(string $subject): CallContextInterface
    {
        return new CallContext($subject);
    }
}
