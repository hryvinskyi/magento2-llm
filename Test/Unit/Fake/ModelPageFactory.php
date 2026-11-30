<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Protocol\ModelPageFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterface;
use Hryvinskyi\Llm\Model\Data\ModelPage;

/**
 * Builds real model pages without the object manager
 */
class ModelPageFactory implements ModelPageFactoryInterface
{
    public function create(array $models, string $nextCursor = ''): ModelPageInterface
    {
        return new ModelPage($models, $nextCursor);
    }

    public function unreadable(): ModelPageInterface
    {
        return new ModelPage([], '', false);
    }
}
