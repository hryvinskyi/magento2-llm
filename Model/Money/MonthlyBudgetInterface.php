<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Magento\Framework\Exception\LocalizedException;

/**
 * The month's money budget, on top of each feature's daily limit: what priced calls cost in a UTC calendar month,
 * and what calls in flight have reserved of it.
 *
 * Amounts are billionths of a US dollar. A call is reserved before it is sent only when the policy is pause, a
 * budget is set and the call is priced; it is settled after with its actual cost, which replaces the reservation.
 * A reservation stops counting when it expires, so a process that ends between reserving and settling does not
 * keep the money reserved for the rest of the month.
 *
 * A caller must not hold a database transaction open across any method: the row lock a reservation takes would be
 * held until the caller commits, and a spend written inside a transaction that rolls back would be lost with it.
 */
interface MonthlyBudgetInterface
{
    /**
     * Reserve an amount of the month's budget; the reservation's id, or null when it does not fit
     *
     * It does not fit when the month's spend, its reservations that have not expired and this amount together pass
     * the budget. Of two processes asking for the last of a budget at once, exactly one gets it.
     *
     * @param string $month `YYYY-MM`
     * @param int $amountNano 0 or more
     * @param int $budgetNano 0 or more
     * @return int|null
     * @throws InvalidRequestException when the month is not one or an amount is negative
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function reserve(string $month, int $amountNano, int $budgetNano): ?int;

    /**
     * Add a call's actual cost to the month and drop its reservation; the month's spend after
     *
     * The actual cost may pass what was reserved (a model that reasons beyond its output cap): the month can pass
     * its budget by that difference and no more.
     *
     * @param int|null $reservationId null when the call reserved nothing
     * @param string $month `YYYY-MM`, the month the call was reserved in or made in
     * @param int $costNano 0 or more
     * @return int
     * @throws InvalidRequestException when the month is not one or the cost is negative
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function settle(?int $reservationId, string $month, int $costNano): int;

    /**
     * Drop a reservation of a call that was not sent after all
     *
     * @param int $reservationId
     * @return void
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function release(int $reservationId): void;

    /**
     * What priced calls cost in the month the clock is in
     *
     * @return int
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function spentThisMonth(): int;

    /**
     * What calls in flight have reserved of the month the clock is in, counting only reservations not expired
     *
     * @return int
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function reservedThisMonth(): int;
}
