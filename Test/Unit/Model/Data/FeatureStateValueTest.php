<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\FeatureStateValue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A feature's state carries a since only when the key is refused and an until exactly when it ends by itself
 */
class FeatureStateValueTest extends TestCase
{
    public function testARefusedKeyKeepsItsSince(): void
    {
        $since = new \DateTimeImmutable('@1773565500');
        $state = new FeatureStateValue(FeatureState::KeyRefused, $since);

        self::assertSame(FeatureState::KeyRefused, $state->getState());
        self::assertSame($since, $state->getSince());
        self::assertNull($state->getUntil());
        self::assertNull((new FeatureStateValue(FeatureState::KeyRefused))->getSince());
    }

    public function testAPauseKeepsItsUntil(): void
    {
        $until = new \DateTimeImmutable('@1775001600');

        self::assertSame($until, (new FeatureStateValue(FeatureState::BudgetPaused, null, $until))->getUntil());
        self::assertSame($until, (new FeatureStateValue(FeatureState::DailyLimitReached, null, $until))->getUntil());
    }

    #[DataProvider('invalidStates')]
    public function testAMomentThatDoesNotBelongIsRefused(
        FeatureState $state,
        ?\DateTimeImmutable $since,
        ?\DateTimeImmutable $until
    ): void {
        try {
            new FeatureStateValue($state, $since, $until);
            self::fail('The state was built.');
        } catch (InvalidRequestException $exception) {
            self::assertSame(InvalidRequestException::REASON_FEATURE_STATE, $exception->getReason());
        }
    }

    /**
     * @return array<string, array{0: FeatureState, 1: \DateTimeImmutable|null, 2: \DateTimeImmutable|null}>
     */
    public static function invalidStates(): array
    {
        $moment = new \DateTimeImmutable('@1773582000');

        return [
            'since on a paused budget' => [FeatureState::BudgetPaused, $moment, $moment],
            'since on available' => [FeatureState::Available, $moment, null],
            'until on a refused key' => [FeatureState::KeyRefused, $moment, $moment],
            'until on available' => [FeatureState::Available, null, $moment],
            'until on a feature that is off' => [FeatureState::FeatureOff, null, $moment],
            'a paused budget without until' => [FeatureState::BudgetPaused, null, null],
            'a spent daily limit without until' => [FeatureState::DailyLimitReached, null, null],
        ];
    }
}
