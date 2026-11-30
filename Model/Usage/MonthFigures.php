<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;

/**
 * What a UTC month counted and spent, the budget it is held to, and where it is heading at the pace so far;
 * built through UsageFiguresFactoryInterface.
 *
 * The counts come from the daily usage, the spend from the month's money: the same figure the budget is decided
 * on. Amounts are billionths of a US dollar.
 */
class MonthFigures
{
    /**
     * @param string $month
     * @param int $calls
     * @param int $failed
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $unpriced
     * @param int $spentNano
     * @param AtLimitPolicy $policy
     * @param string $resetsAt
     * @param int $projectedNano
     * @param int|null $budgetNano
     * @param float|null $shareUsed
     * @param string|null $runsOutOn
     */
    public function __construct(
        private readonly string $month,
        private readonly int $calls,
        private readonly int $failed,
        private readonly int $inputTokens,
        private readonly int $outputTokens,
        private readonly int $unpriced,
        private readonly int $spentNano,
        private readonly AtLimitPolicy $policy,
        private readonly string $resetsAt,
        private readonly int $projectedNano,
        private readonly ?int $budgetNano = null,
        private readonly ?float $shareUsed = null,
        private readonly ?string $runsOutOn = null
    ) {
    }

    /**
     * The month, `YYYY-MM`
     *
     * @return string
     */
    public function getMonth(): string
    {
        return $this->month;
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
     * Calls that were not answered
     *
     * @return int
     */
    public function getFailed(): int
    {
        return $this->failed;
    }

    /**
     * Tokens sent
     *
     * @return int
     */
    public function getInputTokens(): int
    {
        return $this->inputTokens;
    }

    /**
     * Tokens that came back
     *
     * @return int
     */
    public function getOutputTokens(): int
    {
        return $this->outputTokens;
    }

    /**
     * Calls whose cost is not known
     *
     * @return int
     */
    public function getUnpriced(): int
    {
        return $this->unpriced;
    }

    /**
     * What the month's priced calls cost
     *
     * @return int
     */
    public function getSpentNano(): int
    {
        return $this->spentNano;
    }

    /**
     * What happens when the budget is used up
     *
     * @return AtLimitPolicy
     */
    public function getPolicy(): AtLimitPolicy
    {
        return $this->policy;
    }

    /**
     * When the budget starts again: the first instant of the next month, UTC `YYYY-MM-DD HH:MM:SS`
     *
     * @return string
     */
    public function getResetsAt(): string
    {
        return $this->resetsAt;
    }

    /**
     * What the month will have cost at the pace so far; the spend itself once the month is over
     *
     * @return int
     */
    public function getProjectedNano(): int
    {
        return $this->projectedNano;
    }

    /**
     * The month's budget; null when none is set
     *
     * @return int|null
     */
    public function getBudgetNano(): ?int
    {
        return $this->budgetNano;
    }

    /**
     * How much of the budget is spent, 1.0 for all of it and more when past it; null without a budget
     *
     * @return float|null
     */
    public function getShareUsed(): ?float
    {
        return $this->shareUsed;
    }

    /**
     * The UTC date the budget runs out at the pace so far, `YYYY-MM-DD`; null when it does not this month
     *
     * @return string|null
     */
    public function getRunsOutOn(): ?string
    {
        return $this->runsOutOn;
    }
}
