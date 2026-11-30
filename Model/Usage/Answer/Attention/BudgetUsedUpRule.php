<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer\Attention;

/**
 * The month's budget is used up: it beats every other reason, since what happens next (a pause until the next month,
 * or spending past the budget) is the page's first news
 *
 * @phpstan-import-type Situation from AttentionRuleInterface
 */
class BudgetUsedUpRule implements AttentionRuleInterface
{
    /**
     * The strip's kind
     */
    public const KIND = 'budget_used_up';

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
        return 10;
    }

    /**
     * @inheritDoc
     */
    public function applies(array $situation): bool
    {
        return $situation['currentMonth']
            && $situation['budgetActive']
            && $situation['shareUsed'] !== null
            && $situation['shareUsed'] >= 1.0;
    }
}
