<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer\Attention;

/**
 * One reason the Usage page's attention strip may show, and when it does
 *
 * The rules are asked in order of priority, lowest first, and the first that applies is the strip's kind. A module adds
 * a rule as an item of AttentionRules' `rules` argument; none is edited to add another.
 *
 * @phpstan-type Situation array{
 *     currentMonth: bool,
 *     budgetActive: bool,
 *     shareUsed: float|null,
 *     warnsAt80: bool,
 *     keyRefused: bool
 * }
 */
interface AttentionRuleInterface
{
    /**
     * The strip's kind when the rule applies: lower-case letters, digits and underscores
     *
     * @return string
     */
    public function getKind(): string;

    /**
     * Where the rule stands among the others: a lower number is asked first
     *
     * @return int
     */
    public function getPriority(): int;

    /**
     * Whether the strip shows this rule's reason
     *
     * `currentMonth`: the page shows the month the module's clock is in; `budgetActive`: a monthly budget is set and
     * counts the writing provider's default model (it has a price); `shareUsed`: how much of the budget the month
     * spent, null without a budget; `warnsAt80`: the admin asked to be warned at 80 %; `keyRefused`: the writing
     * provider refused its stored key.
     *
     * @param Situation $situation
     * @return bool
     */
    public function applies(array $situation): bool;
}
