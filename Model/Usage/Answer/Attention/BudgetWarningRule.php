<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer\Attention;

/**
 * 80 % of the month's budget is spent and the admin asked to be warned then
 *
 * @phpstan-import-type Situation from AttentionRuleInterface
 */
class BudgetWarningRule implements AttentionRuleInterface
{
    /**
     * The strip's kind
     */
    public const KIND = 'budget_80';

    /**
     * The share of the budget the warning starts at
     */
    public const SHARE = 0.8;

    /**
     * @inheritDoc
     */
    public function getKind(): string
    {
        return self::KIND;
    }

    /**
     * @inheritDoc
     */
    public function getPriority(): int
    {
        return 30;
    }

    /**
     * @inheritDoc
     */
    public function applies(array $situation): bool
    {
        return $situation['currentMonth']
            && $situation['budgetActive']
            && $situation['warnsAt80']
            && $situation['shareUsed'] !== null
            && $situation['shareUsed'] >= self::SHARE;
    }
}
