<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

/**
 * What one UTC day counted, every feature together; built through UsageFiguresFactoryInterface
 */
class DayFigures
{
    /**
     * @param string $day
     * @param int $calls
     * @param int $costNano
     */
    public function __construct(
        private readonly string $day,
        private readonly int $calls,
        private readonly int $costNano
    ) {
    }

    /**
     * The UTC date, `YYYY-MM-DD`
     *
     * @return string
     */
    public function getDay(): string
    {
        return $this->day;
    }

    /**
     * Calls that got as far as a provider
     *
     * @return int
     */
    public function getCalls(): int
    {
        return $this->calls;
    }

    /**
     * What the priced calls cost, in billionths of a US dollar
     *
     * @return int
     */
    public function getCostNano(): int
    {
        return $this->costNano;
    }
}
