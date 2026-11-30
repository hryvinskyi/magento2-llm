<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;

/**
 * The month's money budget, kept in the store by the module's clock in UTC.
 *
 * A reservation expires twice the store's "give up after" timeout plus EXPIRY_MARGIN_SECONDS after it is made: long
 * enough for the request and its one retry, after which the transport has given up. A call whose requests together
 * take longer (a decision split into several requests) can outlive its reservation; it is still settled with its
 * actual cost, so the month's spend is right even when the reservation stopped counting early.
 *
 * Nothing here reads an amount to decide what to write: whether a reservation fits is decided inside the store's
 * transaction, under the month's row lock.
 */
class MonthlyBudget implements MonthlyBudgetInterface
{
    /**
     * Seconds a reservation outlives two full timeouts of its call
     */
    public const EXPIRY_MARGIN_SECONDS = 30;

    /**
     * @param SpendStoreInterface $store
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     * @param MonthCalendar $months
     * @param CallLimitsInterface $callLimits
     */
    public function __construct(
        private readonly SpendStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar,
        private readonly MonthCalendar $months,
        private readonly CallLimitsInterface $callLimits
    ) {
    }

    /**
     * @inheritDoc
     */
    public function reserve(string $month, int $amountNano, int $budgetNano): ?int
    {
        $this->months->assertMonth($month);
        $this->assertAmount($amountNano, 'A reservation');
        $this->assertAmount($budgetNano, 'A budget');
        $now = $this->clock->now();
        $expiresAt = $now + 2 * $this->callLimits->timeoutSeconds() + self::EXPIRY_MARGIN_SECONDS;

        return $this->store->reserve(
            $month,
            $amountNano,
            $budgetNano,
            $this->calendar->dateTime($now),
            $this->calendar->dateTime($expiresAt)
        );
    }

    /**
     * @inheritDoc
     */
    public function settle(?int $reservationId, string $month, int $costNano): int
    {
        $this->months->assertMonth($month);
        $this->assertAmount($costNano, 'A cost');

        return $this->store->settle($reservationId, $month, $costNano);
    }

    /**
     * @inheritDoc
     */
    public function release(int $reservationId): void
    {
        $this->store->release($reservationId);
    }

    /**
     * @inheritDoc
     */
    public function spentThisMonth(): int
    {
        return $this->store->spent($this->months->currentMonth());
    }

    /**
     * @inheritDoc
     */
    public function reservedThisMonth(): int
    {
        return $this->store->reserved(
            $this->months->currentMonth(),
            $this->calendar->dateTime($this->clock->now())
        );
    }

    /**
     * Refuse a negative amount
     *
     * @param int $nano
     * @param string $what
     * @return void
     * @throws InvalidRequestException
     */
    private function assertAmount(int $nano, string $what): void
    {
        if ($nano < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_AMOUNT,
                sprintf('%s is 0 or more billionths of a US dollar; got %d.', $what, $nano)
            );
        }
    }
}
