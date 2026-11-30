<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\MomentFactoryInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Health\ProviderHealthInterface;
use Hryvinskyi\Llm\Model\Money\CallSpending;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;

/**
 * A feature's state, decided by the classes a call runs through, in the order the call runs them:
 * 1. the feature's standing (FeatureStandingsInterface, as the call flow reads it): the module switched off, the
 *    feature switched off, nothing to serve it, or a provider that refused the stored key — the last with the
 *    moment of the first refusal;
 * 2. the money (CallSpending): the budget pauses the connection, until the first instant of the next month;
 * 3. the daily limit (BudgetInterface): a limit above 0 that today's attempts have reached, until the next
 *    midnight.
 * Otherwise the feature is available. Every moment is in UTC.
 *
 * It only looks: it reserves no attempt and no money. The connection it reads is built for this one question and
 * dropped; nothing of it leaves this class.
 */
class FeatureStateReader implements FeatureStateReaderInterface
{
    /**
     * @param FeatureStandingsInterface $standings
     * @param ProviderHealthInterface $health
     * @param CallSpending $spending
     * @param BudgetInterface $budget
     * @param MonthCalendar $months
     * @param UtcCalendar $calendar
     * @param ClockInterface $clock
     * @param MomentFactoryInterface $moments
     * @param FeatureStateFactoryInterface $states
     */
    public function __construct(
        private readonly FeatureStandingsInterface $standings,
        private readonly ProviderHealthInterface $health,
        private readonly CallSpending $spending,
        private readonly BudgetInterface $budget,
        private readonly MonthCalendar $months,
        private readonly UtcCalendar $calendar,
        private readonly ClockInterface $clock,
        private readonly MomentFactoryInterface $moments,
        private readonly FeatureStateFactoryInterface $states
    ) {
    }

    /**
     * @inheritDoc
     */
    public function of(string $featureKey): FeatureStateInterface
    {
        $standing = $this->standings->standing($featureKey);
        $stop = $standing->getStop();
        if ($stop === FeatureState::KeyRefused) {
            return $this->states->create($stop, $this->health->refusedSince($standing->getProviderCode()));
        }
        if ($stop !== null) {
            return $this->states->create($stop);
        }
        $settings = $standing->getSettings();
        $connection = $settings->getConnection();
        if ($connection === null) {
            return $this->states->create(FeatureState::NotConfigured);
        }
        if ($this->spending->pauses($connection)) {
            return $this->states->create(
                FeatureState::BudgetPaused,
                null,
                $this->moments->create($this->months->nextMonthStarts())
            );
        }
        $dailyLimit = $settings->getDailyLimit();
        if ($dailyLimit > 0 && $this->budget->usedToday($featureKey) >= $dailyLimit) {
            return $this->states->create(
                FeatureState::DailyLimitReached,
                null,
                $this->moments->create($this->calendar->nextDayStarts($this->clock->now()))
            );
        }

        return $this->states->create(FeatureState::Available);
    }
}
