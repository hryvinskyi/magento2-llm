<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\MonthlyUsageInterface;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Money\MonthlyBudgetInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

#[DbIsolation(true)]
class MonthlyUsageTest extends TestCase
{
    use DeclaresTestProviders;

    #[Config('hryvinskyi_llm/limits/monthly_budget', '12.50')]
    public function testThePublicAmountsReflectConfiguredDollarsAndSettledCosts(): void
    {
        $month = $this->service(MonthCalendar::class)->currentMonth();
        $spent = $this->service(MonthlyBudgetInterface::class)->settle(null, $month, 80_000_000);
        $usage = $this->service(MonthlyUsageInterface::class)->current();

        self::assertSame(12_500_000_000, $usage['budgetNano']);
        self::assertSame($spent, $usage['spentNano']);
    }
}
