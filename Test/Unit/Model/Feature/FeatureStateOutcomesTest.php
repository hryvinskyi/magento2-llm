<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Model\Feature\FeatureStateOutcomes;
use PHPUnit\Framework\TestCase;

/**
 * Each state that stops a call names the outcome and the reason the call ends with
 */
class FeatureStateOutcomesTest extends TestCase
{
    public function testEveryStateHasItsOutcomeAndReason(): void
    {
        $expected = [
            'available' => [null, ''],
            'module_off' => [Outcome::Off, CoreReasonInterface::MODULE_OFF],
            'feature_off' => [Outcome::Off, CoreReasonInterface::FEATURE_OFF],
            'not_configured' => [Outcome::NotConfigured, ''],
            'key_refused' => [Outcome::NotConfigured, CoreReasonInterface::CREDENTIAL_REFUSED],
            'budget_paused' => [Outcome::OverBudget, CoreReasonInterface::MONTHLY_BUDGET],
            'daily_limit_reached' => [Outcome::OverBudget, CoreReasonInterface::DAILY_LIMIT],
        ];
        $outcomes = new FeatureStateOutcomes();

        self::assertCount(count(FeatureState::cases()), $expected, 'A new state needs its outcome and reason.');
        foreach (FeatureState::cases() as $state) {
            self::assertSame($expected[$state->value][0], $outcomes->outcomeOf($state), $state->value);
            self::assertSame($expected[$state->value][1], $outcomes->reasonOf($state), $state->value);
        }
    }

    public function testOnlyAvailableStopsNothing(): void
    {
        foreach (FeatureState::cases() as $state) {
            self::assertSame(
                $state->isAvailable(),
                (new FeatureStateOutcomes())->outcomeOf($state) === null,
                $state->value
            );
        }
    }
}
