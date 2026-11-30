<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Magento\Framework\Exception\LocalizedException;

/**
 * The stored money of each UTC month: what calls cost, and what calls in flight have reserved.
 *
 * Amounts are billionths of a US dollar; months are `YYYY-MM`; moments are UTC `YYYY-MM-DD HH:MM:SS`. Each method is
 * one statement, or one short transaction of its own that starts and ends inside the method. A caller must not hold
 * a database transaction open across a call: a lock taken inside it would be held until the caller commits, and a
 * spend written inside a transaction that rolls back would be lost with it.
 */
interface SpendStoreInterface
{
    /**
     * Reserve an amount of the month's budget; the reservation's id, or null when it does not fit
     *
     * Makes sure the month's row exists, then in one transaction locks that row, sums the month's spend and the
     * reservations that have not expired at the moment given, and inserts the reservation only when the spend, those
     * reservations and the amount together stay within the budget. Two processes reserving for the same month take
     * turns on the row lock, so the second sums what the first has reserved and the last money goes to one of them.
     *
     * @param string $month
     * @param int $amountNano 0 or more
     * @param int $budgetNano 0 or more
     * @param string $now the moment that decides which reservations still count
     * @param string $expiresAt when this reservation stops counting
     * @return int|null
     * @throws LocalizedException when the tables cannot be reached
     */
    public function reserve(
        string $month,
        int $amountNano,
        int $budgetNano,
        string $now,
        string $expiresAt
    ): ?int;

    /**
     * Add a call's cost to the month's spend and drop its reservation, in one transaction; the month's spend after
     *
     * Makes sure the month's row exists first. The row is locked before the reservation is deleted, the order a
     * reservation takes them in, so the two never wait on each other. A reservation already deleted (expired and
     * purged) is not missed: the cost is added all the same.
     *
     * @param int|null $reservationId null when the call reserved nothing
     * @param string $month
     * @param int $costNano 0 or more
     * @return int
     * @throws LocalizedException when the tables cannot be reached
     */
    public function settle(?int $reservationId, string $month, int $costNano): int;

    /**
     * Drop a reservation without adding anything to the spend
     *
     * @param int $reservationId
     * @return void
     * @throws LocalizedException when the table cannot be reached
     */
    public function release(int $reservationId): void;

    /**
     * What the month's calls cost; 0 when the month has no row
     *
     * @param string $month
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function spent(string $month): int;

    /**
     * The sum of the month's reservations that have not expired at a moment
     *
     * @param string $month
     * @param string $now
     * @return int
     * @throws LocalizedException when the table cannot be reached
     */
    public function reserved(string $month, string $now): int;
}
