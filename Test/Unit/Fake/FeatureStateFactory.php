<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;
use Hryvinskyi\Llm\Model\Data\FeatureStateValue;
use Hryvinskyi\Llm\Model\Feature\FeatureStateFactoryInterface;

/**
 * Builds real feature states without the object manager
 */
class FeatureStateFactory implements FeatureStateFactoryInterface
{
    public function create(
        FeatureState $state,
        ?\DateTimeImmutable $since = null,
        ?\DateTimeImmutable $until = null
    ): FeatureStateInterface {
        return new FeatureStateValue($state, $since, $until);
    }
}
