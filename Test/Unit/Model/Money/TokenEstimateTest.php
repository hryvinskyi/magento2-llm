<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Model\Money\TokenEstimate;
use PHPUnit\Framework\TestCase;

/**
 * An input is counted as one token for every three bytes sent, rounded up
 */
class TokenEstimateTest extends TestCase
{
    public function testNothingSentIsNoToken(): void
    {
        self::assertSame(0, (new TokenEstimate())->tokensOf([]));
        self::assertSame(0, (new TokenEstimate())->tokensOf(['', '']));
    }

    public function testBytesAreRoundedUpToWholeTokens(): void
    {
        $estimate = new TokenEstimate();

        self::assertSame(1, $estimate->tokensOf(['a']));
        self::assertSame(1, $estimate->tokensOf(['abc']));
        self::assertSame(2, $estimate->tokensOf(['abcd']));
    }

    public function testEveryTextSentCountsTogether(): void
    {
        self::assertSame(3, (new TokenEstimate())->tokensOf(['abcd', 'efgh', 'i']));
    }

    public function testBytesNotCharactersAreCounted(): void
    {
        self::assertSame(2, (new TokenEstimate())->tokensOf(['ééé']));
    }
}
