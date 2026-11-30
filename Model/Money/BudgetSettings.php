<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Reads the money budget from the store configuration, default scope, at `hryvinskyi_llm/limits/monthly_budget`,
 * `…/at_limit` and `…/warn_80`.
 *
 * A budget that is empty, or that a hand edit left outside the grammar the settings screen accepts, is no budget:
 * the per-feature daily limits still bound every feature. A policy other than `warn` is `pause`.
 */
class BudgetSettings implements BudgetSettingsInterface
{
    public const PATH_MONTHLY_BUDGET = 'hryvinskyi_llm/limits/monthly_budget';
    public const PATH_AT_LIMIT = 'hryvinskyi_llm/limits/at_limit';
    public const PATH_WARN_80 = 'hryvinskyi_llm/limits/warn_80';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param BudgetAmount $amounts
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly BudgetAmount $amounts
    ) {
    }

    /**
     * @inheritDoc
     */
    public function budgetNano(): ?int
    {
        $stored = trim($this->read(self::PATH_MONTHLY_BUDGET));

        return $stored === '' ? null : $this->amounts->nanoOf($stored);
    }

    /**
     * @inheritDoc
     */
    public function atLimit(): AtLimitPolicy
    {
        return AtLimitPolicy::tryFrom(trim($this->read(self::PATH_AT_LIMIT))) ?? AtLimitPolicy::Pause;
    }

    /**
     * @inheritDoc
     */
    public function warnsAt80(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_WARN_80);
    }

    /**
     * One setting as a string; empty when it is not set or not a scalar
     *
     * @param string $path
     * @return string
     */
    private function read(string $path): string
    {
        $value = $this->scopeConfig->getValue($path);

        return is_scalar($value) ? (string) $value : '';
    }
}
