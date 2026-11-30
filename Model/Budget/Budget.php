<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Budget;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;

/**
 * Each feature's daily limit, counted in the store on the UTC day of the module's clock.
 *
 * A reserve opens the day's row and then asks the store for one conditional update, so the database alone decides
 * whether an attempt is left. Nothing here reads the count to decide what to write.
 */
class Budget implements BudgetInterface
{
    /**
     * @param BudgetStoreInterface $store
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     */
    public function __construct(
        private readonly BudgetStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar
    ) {
    }

    /**
     * @inheritDoc
     */
    public function reserve(string $featureKey, int $dailyLimit): bool
    {
        if ($dailyLimit < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_DAILY_LIMIT,
                sprintf('A daily limit is 0 or more; got %d for feature "%s".', $dailyLimit, $featureKey)
            );
        }
        $day = $this->today();
        $this->store->openDay($featureKey, $day);
        if ($dailyLimit === 0) {
            $this->store->count($featureKey, $day, 1);

            return true;
        }

        return $this->store->takeOne($featureKey, $day, $dailyLimit);
    }

    /**
     * @inheritDoc
     */
    public function add(string $featureKey, int $attempts): void
    {
        if ($attempts <= 0) {
            return;
        }
        $day = $this->today();
        $this->store->openDay($featureKey, $day);
        $this->store->count($featureKey, $day, $attempts);
    }

    /**
     * @inheritDoc
     */
    public function usedToday(string $featureKey): int
    {
        return $this->store->attempts($featureKey, $this->today());
    }

    /**
     * The UTC date of the clock's moment
     *
     * @return string
     */
    private function today(): string
    {
        return $this->calendar->day($this->clock->now());
    }
}
