<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\BudgetAmount;
use Hryvinskyi\Llm\Model\Money\BudgetSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ScopeConfig;
use PHPUnit\Framework\TestCase;

/**
 * The money budget's settings are read as usable values whatever is stored
 */
class BudgetSettingsTest extends TestCase
{
    public function testNothingStoredIsNoBudgetPauseAndNoWarning(): void
    {
        $settings = $this->settings([]);

        self::assertNull($settings->budgetNano());
        self::assertSame(AtLimitPolicy::Pause, $settings->atLimit());
        self::assertFalse($settings->warnsAt80());
    }

    public function testAStoredBudgetIsReadInBillionthsOfADollar(): void
    {
        self::assertSame(
            12500000000,
            $this->settings([BudgetSettings::PATH_MONTHLY_BUDGET => ' 12.50 '])->budgetNano()
        );
        self::assertSame(0, $this->settings([BudgetSettings::PATH_MONTHLY_BUDGET => '0'])->budgetNano());
    }

    public function testAnEmptyOrUnreadableBudgetIsNoBudget(): void
    {
        self::assertNull($this->settings([BudgetSettings::PATH_MONTHLY_BUDGET => ''])->budgetNano());
        self::assertNull($this->settings([BudgetSettings::PATH_MONTHLY_BUDGET => 'ten'])->budgetNano());
        self::assertNull($this->settings([BudgetSettings::PATH_MONTHLY_BUDGET => ['5']])->budgetNano());
    }

    public function testThePolicyIsWarnOnlyWhenWarnIsStored(): void
    {
        self::assertSame(AtLimitPolicy::Warn, $this->settings([BudgetSettings::PATH_AT_LIMIT => 'warn'])->atLimit());
        self::assertSame(AtLimitPolicy::Pause, $this->settings([BudgetSettings::PATH_AT_LIMIT => 'pause'])->atLimit());
        self::assertSame(AtLimitPolicy::Pause, $this->settings([BudgetSettings::PATH_AT_LIMIT => 'stop'])->atLimit());
    }

    public function testTheWarningIsReadAsAFlag(): void
    {
        self::assertTrue($this->settings([BudgetSettings::PATH_WARN_80 => '1'])->warnsAt80());
        self::assertFalse($this->settings([BudgetSettings::PATH_WARN_80 => '0'])->warnsAt80());
    }

    public function testOnlyPauseReserves(): void
    {
        self::assertTrue(AtLimitPolicy::Pause->reserves());
        self::assertFalse(AtLimitPolicy::Warn->reserves());
    }

    /**
     * @param array<string, mixed> $values
     * @return BudgetSettings
     */
    private function settings(array $values): BudgetSettings
    {
        return new BudgetSettings(new ScopeConfig($values), new BudgetAmount());
    }
}
