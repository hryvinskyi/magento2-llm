<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Api\Data;

use Hryvinskyi\Llm\Api\Data\Outcome;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OutcomeTest extends TestCase
{
    public function testOnlyAnAnsweredCallIsAnswered(): void
    {
        self::assertTrue(Outcome::Answered->isAnswered());
    }

    #[DataProvider('refusals')]
    public function testEveryOtherOutcomeIsNotAnswered(Outcome $outcome): void
    {
        self::assertFalse($outcome->isAnswered());
    }

    public function testTheStoredValuesAreSnakeCase(): void
    {
        self::assertSame(
            ['answered', 'off', 'not_configured', 'over_budget', 'timed_out', 'failed', 'malformed', 'refused'],
            array_map(static fn (Outcome $outcome): string => $outcome->value, Outcome::cases())
        );
    }

    /**
     * @return array<string, array{0: Outcome}>
     */
    public static function refusals(): array
    {
        $refusals = [];
        foreach (Outcome::cases() as $outcome) {
            if ($outcome !== Outcome::Answered) {
                $refusals[$outcome->value] = [$outcome];
            }
        }

        return $refusals;
    }
}
