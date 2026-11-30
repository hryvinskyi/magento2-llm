<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Model\Data\DecisionRequest;

/**
 * Builds real decision requests without the object manager
 */
class DecisionRequestFactory implements DecisionRequestFactoryInterface
{
    public function create(string $state, array $questions): DecisionRequestInterface
    {
        return new DecisionRequest($state, $questions);
    }
}
