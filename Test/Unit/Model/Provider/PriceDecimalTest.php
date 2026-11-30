<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Provider;

use Hryvinskyi\Llm\Model\Provider\PriceDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Dollars per million tokens become billionths of a dollar per token, digit by digit
 */
class PriceDecimalTest extends TestCase
{
    #[DataProvider('prices')]
    public function testAPriceIsReadIntoNanoDollarsPerToken(string $price, ?int $nano): void
    {
        self::assertSame($nano, (new PriceDecimal())->nanoPerToken($price));
    }

    /**
     * @return array<string, array{0: string, 1: int|null}>
     */
    public static function prices(): array
    {
        return [
            'one and a quarter' => ['1.25', 1250],
            'three decimals' => ['0.075', 75],
            'a whole number' => ['15', 15000],
            'zero' => ['0', 0],
            'zero with decimals' => ['0.000', 0],
            'one decimal' => ['2.5', 2500],
            'the largest' => ['999999.999', 999999999],
            'a value a float would round' => ['0.003', 3],
            'a comma' => ['1,5', null],
            'a minus' => ['-1', null],
            'four decimals' => ['0.0001', null],
            'a leading zero' => ['05', null],
            'seven integer digits' => ['1000000', null],
            'a plus' => ['+1', null],
            'a space' => [' 1', null],
            'a trailing line break' => ["1\n", null],
            'an exponent' => ['1e3', null],
            'empty' => ['', null],
            'a point only' => ['.', null],
            'no integer part' => ['.5', null],
        ];
    }
}
