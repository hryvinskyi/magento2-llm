<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\MonthlyUsageInterface;
use Hryvinskyi\Llm\Model\Money\BudgetSettingsInterface;
use Hryvinskyi\Llm\Model\Money\MonthlyBudgetInterface;

class MonthlyUsage implements MonthlyUsageInterface
{
    /**
     * @param BudgetSettingsInterface $settings
     * @param MonthlyBudgetInterface $budget
     */
    public function __construct(
        private readonly BudgetSettingsInterface $settings,
        private readonly MonthlyBudgetInterface $budget
    ) {
    }

    /**
     * @inheritDoc
     */
    public function current(): array
    {
        try {
            $spent = $this->budget->spentThisMonth();
        } catch (\Exception) {
            $spent = null;
        }

        return ['budgetNano' => $this->settings->budgetNano(), 'spentNano' => $spent];
    }
}
