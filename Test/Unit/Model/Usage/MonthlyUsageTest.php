<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage;

use Hryvinskyi\Llm\Model\Money\MonthlyBudgetInterface;
use Hryvinskyi\Llm\Model\Usage\MonthlyUsage;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetSettings;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class MonthlyUsageTest extends TestCase
{
    public function testSpendIsIndependentOfTheLimitAndRemainsCurrentBetweenReads(): void
    {
        $settings = new BudgetSettings();
        $money = $this->createStub(MonthlyBudgetInterface::class);
        $money->method('spentThisMonth')->willReturn(123, 456);
        $money->method('reservedThisMonth')->willReturn(789);
        $usage = new MonthlyUsage($settings, $money);

        self::assertSame(['budgetNano' => null, 'spentNano' => 123], $usage->current());
        $settings->budgetNano = 0;
        self::assertSame(['budgetNano' => 0, 'spentNano' => 456], $usage->current());
    }

    public function testAnUnreadableSpendLeavesTheKnownBudgetIntact(): void
    {
        $money = $this->createStub(MonthlyBudgetInterface::class);
        $money->method('spentThisMonth')->willThrowException(new LocalizedException(__('Unavailable')));
        $usage = new MonthlyUsage(new BudgetSettings(2_000_000_000), $money);

        self::assertSame(['budgetNano' => 2_000_000_000, 'spentNano' => null], $usage->current());
    }
}
