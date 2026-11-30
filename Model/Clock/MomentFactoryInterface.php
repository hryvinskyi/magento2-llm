<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Clock;

/**
 * Turns a moment of the module's clock into the date a published type carries, always in UTC
 */
interface MomentFactoryInterface
{
    /**
     * The date of a moment, in UTC
     *
     * @param int $moment seconds since the Unix epoch
     * @return \DateTimeImmutable
     */
    public function create(int $moment): \DateTimeImmutable;
}
