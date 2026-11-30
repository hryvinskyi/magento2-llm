<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

/**
 * What the call journal keeps and for how long, as the merchant set it; every value already within its range
 */
interface JournalSettingsInterface
{
    /**
     * Whether what was asked and what was answered are kept, for looking into a wrong answer
     *
     * @return bool
     */
    public function keepsTexts(): bool;

    /**
     * How many days kept texts stay; never more than the days a line stays
     *
     * @return int
     */
    public function textDays(): int;

    /**
     * How many days a journal line stays
     *
     * @return int
     */
    public function retentionDays(): int;
}
