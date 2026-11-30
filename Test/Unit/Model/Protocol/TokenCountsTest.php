<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Protocol;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Protocol\TokenCountsInterface;
use Hryvinskyi\Llm\Model\Protocol\TokenCounts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A count is an integer the call journal can hold, or 0; a sum stays within what the journal holds
 */
class TokenCountsTest extends TestCase
{
    public function testTheLargestCountIsWhatTheJournalHolds(): void
    {
        self::assertSame(CallRecordInterface::MAX_COUNT, TokenCountsInterface::MAX);
        self::assertSame(4294967295, TokenCountsInterface::MAX);
    }

    #[DataProvider('counts')]
    public function testAnIntegerTheJournalCanHoldIsKept(int $count): void
    {
        self::assertSame($count, (new TokenCounts())->read($count));
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function counts(): array
    {
        return [
            'zero' => [0],
            'one' => [1],
            'a usual count' => [1234],
            'the maximum' => [4294967295],
        ];
    }

    #[DataProvider('notCounts')]
    public function testAnythingElseCountsZero(mixed $value): void
    {
        self::assertSame(0, (new TokenCounts())->read($value));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function notCounts(): array
    {
        return [
            'negative' => [-1],
            'the smallest integer' => [PHP_INT_MIN],
            'a float' => [41.5],
            'a whole float' => [41.0],
            'a numeric string' => ['41'],
            'a big integer kept as a string by the decoder' => ['99999999999999999999'],
            'past the maximum' => [4294967296],
            'the largest integer' => [PHP_INT_MAX],
            'null' => [null],
            'true' => [true],
            'a list' => [[41]],
            'an object' => [(object) ['count' => 41]],
        ];
    }

    public function testASumAddsEveryCount(): void
    {
        self::assertSame(2341, (new TokenCounts())->sum([2000, 300, 41]));
    }

    public function testASumOfNothingIsZero(): void
    {
        self::assertSame(0, (new TokenCounts())->sum([]));
    }

    public function testASumReadsEachValueAsOneCountIs(): void
    {
        self::assertSame(12, (new TokenCounts())->sum([12, -4, '7', 1.5, null, 4294967296]));
    }

    public function testASumPastTheMaximumIsKeptAtTheMaximum(): void
    {
        $counts = new TokenCounts();

        self::assertSame(4294967295, $counts->sum([4294967295, 1]));
        self::assertSame(4294967295, $counts->sum([4294967295, 4294967295, 4294967295]));
        self::assertSame(4294967295, $counts->sum([4294967000, 295]));
        self::assertSame(4294967294, $counts->sum([4294967000, 294]));
    }
}
