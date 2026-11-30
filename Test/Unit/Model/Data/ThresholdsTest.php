<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ThresholdsTest extends TestCase
{
    use AssertsRefusal;

    #[DataProvider('verdicts')]
    public function testAProbabilityBecomesAVerdict(?float $probability, Verdict $expected): void
    {
        $thresholds = (new ThresholdsFactory())->create(0.85, 0.15);

        self::assertSame($expected, $thresholds->verdictOf($probability));
    }

    public function testItKeepsBothThresholds(): void
    {
        $thresholds = (new ThresholdsFactory())->create(0.9, 0.1);

        self::assertSame(0.9, $thresholds->getYesAt());
        self::assertSame(0.1, $thresholds->getNoAt());
    }

    public function testTheWidestPairIsAccepted(): void
    {
        $thresholds = (new ThresholdsFactory())->create(1.0, 0.0);

        self::assertSame(Verdict::Yes, $thresholds->verdictOf(1.0));
        self::assertSame(Verdict::No, $thresholds->verdictOf(0.0));
        self::assertSame(Verdict::Uncertain, $thresholds->verdictOf(0.5));
    }

    #[DataProvider('invalidPairs')]
    public function testThresholdsNeedZeroAtMostNoAtBelowYesAtAtMostOne(float $yesAt, float $noAt): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_THRESHOLDS,
            static fn () => (new ThresholdsFactory())->create($yesAt, $noAt)
        );
    }

    /**
     * @return array<string, array{0: float|null, 1: Verdict}>
     */
    public static function verdicts(): array
    {
        return [
            'at yesAt' => [0.85, Verdict::Yes],
            'just below yesAt' => [0.84, Verdict::Uncertain],
            'at noAt' => [0.15, Verdict::No],
            'just above noAt' => [0.16, Verdict::Uncertain],
            'one' => [1.0, Verdict::Yes],
            'zero' => [0.0, Verdict::No],
            'missing' => [null, Verdict::Uncertain],
            'above one' => [1.2, Verdict::Uncertain],
            'below zero' => [-0.1, Verdict::Uncertain],
            'not a number' => [NAN, Verdict::Uncertain],
        ];
    }

    /**
     * @return array<string, array{0: float, 1: float}>
     */
    public static function invalidPairs(): array
    {
        return [
            'equal' => [0.5, 0.5],
            'inverted' => [0.2, 0.8],
            'yesAt above one' => [1.1, 0.1],
            'noAt below zero' => [0.9, -0.1],
            'yesAt not a number' => [NAN, 0.1],
            'noAt not a number' => [0.9, NAN],
        ];
    }
}
