<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\BudgetSettingsInterface;

/**
 * The money budget's settings as the test sets them: no budget, pause, warn at 80 % unless changed
 */
class BudgetSettings implements BudgetSettingsInterface
{
    /**
     * @param int|null $budgetNano
     * @param AtLimitPolicy $policy
     * @param bool $warnsAt80
     */
    public function __construct(
        public ?int $budgetNano = null,
        public AtLimitPolicy $policy = AtLimitPolicy::Pause,
        public bool $warnsAt80 = true
    ) {
    }

    public function budgetNano(): ?int
    {
        return $this->budgetNano;
    }

    public function atLimit(): AtLimitPolicy
    {
        return $this->policy;
    }

    public function warnsAt80(): bool
    {
        return $this->warnsAt80;
    }
}
