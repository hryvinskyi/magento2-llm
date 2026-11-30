<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Clock\MomentFactoryInterface;

/**
 * Builds the date of a moment, in UTC, without the object manager
 */
class MomentFactory implements MomentFactoryInterface
{
    public function create(int $moment): \DateTimeImmutable
    {
        return new \DateTimeImmutable('@' . $moment);
    }
}
