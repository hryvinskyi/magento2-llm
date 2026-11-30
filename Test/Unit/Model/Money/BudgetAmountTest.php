<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Model\Money\BudgetAmount;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A budget written in US dollars is read into billionths of a dollar without a float
 */
class BudgetAmountTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testAnAmountIsReadExactly(string $dollars, int $nano): void
    {
        self::assertSame($nano, (new BudgetAmount())->nanoOf($dollars));
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function amounts(): array
    {
        return [
            'nothing' => ['0', 0],
            'whole dollars' => ['5', 5000000000],
            'dollars and cents' => ['12.50', 12500000000],
            'one decimal is tens of cents' => ['12.5', 12500000000],
            'one cent' => ['0.01', 10000000],
            'the most' => ['9999999.99', 9999999990000000],
            'a leading zero' => ['05', 5000000000],
        ];
    }

    #[DataProvider('notAmounts')]
    public function testATextThatIsNotAnAmountIsNull(string $dollars): void
    {
        self::assertNull((new BudgetAmount())->nanoOf($dollars));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notAmounts(): array
    {
        return [
            'empty' => [''],
            'eight digits' => ['10000000'],
            'three decimals' => ['1.234'],
            'a comma' => ['12,50'],
            'a sign' => ['-5'],
            'a currency sign' => ['$5'],
            'a bare point' => ['5.'],
            'spaces' => [' 5'],
            'a trailing line break' => ["5\n"],
            'an exponent' => ['1e3'],
        ];
    }
}
