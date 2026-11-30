<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;

/**
 * The money side of one call, from before it is sent until it is settled: its month, its price, the budget it was
 * held to and what it reserved.
 *
 * Valid by construction: the estimate is 0 or more; a call reserves or is refused only when it is priced and held to
 * a budget, and never both. The settings are the ones read when the call was opened, so a call is settled the way it
 * was reserved even when they change while it is in flight.
 */
interface SpendTicketInterface
{
    /**
     * The UTC month the call counts in, `YYYY-MM`: the month it was opened in
     *
     * @return string
     */
    public function getMonth(): string;

    /**
     * The call's price; null when it is not priced
     *
     * @return PriceQuoteInterface|null
     */
    public function getQuote(): ?PriceQuoteInterface;

    /**
     * The estimated input tokens of what the call sends
     *
     * @return int
     */
    public function getEstimatedInputTokens(): int;

    /**
     * The month's budget in billionths of a US dollar; null when none is set
     *
     * @return int|null
     */
    public function getBudgetNano(): ?int;

    /**
     * What happens when the budget is used up
     *
     * @return AtLimitPolicy
     */
    public function getPolicy(): AtLimitPolicy;

    /**
     * Whether the admin is told at 80 % of the budget
     *
     * @return bool
     */
    public function warnsAt80(): bool;

    /**
     * The reservation the call holds; null when it reserved nothing
     *
     * @return int|null
     */
    public function getReservationId(): ?int;

    /**
     * Whether the month's budget refused the call's reservation: the call must not be sent
     *
     * @return bool
     */
    public function isRefused(): bool;
}
