<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

/**
 * The money budget as the store sets it: how much a UTC calendar month may cost, what happens when it is used up,
 * and whether the admin is warned before.
 *
 * Each value is read when it is asked for and is always usable: a stored value that is not one reads as the default.
 */
interface BudgetSettingsInterface
{
    /**
     * The month's budget in billionths of a US dollar; null when none is set
     *
     * @return int|null 0 or more
     */
    public function budgetNano(): ?int;

    /**
     * What happens when the budget is used up; pause unless warn is stored
     *
     * @return AtLimitPolicy
     */
    public function atLimit(): AtLimitPolicy;

    /**
     * Whether the admin is told when the month's spending reaches 80 % of the budget
     *
     * @return bool
     */
    public function warnsAt80(): bool;
}
