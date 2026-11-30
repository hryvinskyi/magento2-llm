<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\ModelPricesInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The money step of a call: what it is priced at, what it reserves of the month's budget, and what it cost.
 *
 * - A call is priced by ModelPricesInterface: the provider's catalogue, else the merchant's manual price, else
 *   none. A call without a price is never counted, reserved or stopped by the money budget; the daily limit still
 *   applies.
 * - Only when the policy is pause, a budget is set and the call is priced does the call reserve its estimated input
 *   and its whole output cap at the price before it is sent; a reservation that does not fit refuses the call.
 * - After the call its cost replaces the reservation on the month's spend. A priced call is added to the spend
 *   whether or not a budget is set, so the month's spend is always known; with a budget the notices follow.
 * - The month is the one the call was opened in, so a call made across midnight at the end of a month counts in the
 *   month it reserved in.
 * The caller decides what a failure of each step means; nothing here catches.
 */
class CallSpending
{
    /**
     * @param ModelPricesInterface $prices
     * @param BudgetSettingsInterface $settings
     * @param MonthlyBudgetInterface $budget
     * @param MonthCalendar $months
     * @param TokenEstimate $estimate
     * @param CallCost $costs
     * @param BudgetNotices $notices
     * @param SpendTicketFactoryInterface $tickets
     */
    public function __construct(
        private readonly ModelPricesInterface $prices,
        private readonly BudgetSettingsInterface $settings,
        private readonly MonthlyBudgetInterface $budget,
        private readonly MonthCalendar $months,
        private readonly TokenEstimate $estimate,
        private readonly CallCost $costs,
        private readonly BudgetNotices $notices,
        private readonly SpendTicketFactoryInterface $tickets
    ) {
    }

    /**
     * Price a call about to be sent and, when the budget holds it to one, reserve its likely cost
     *
     * @param ConnectionInterface $connection
     * @param list<string> $sentTexts what the request sends
     * @param int $outputCap the most output tokens the request may use, after the store's ceiling
     * @return SpendTicketInterface refused when the reservation does not fit
     * @throws InvalidDeclarationException when the provider's catalogue is declared wrong
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function open(ConnectionInterface $connection, array $sentTexts, int $outputCap): SpendTicketInterface
    {
        $month = $this->months->currentMonth();
        $estimate = $this->estimate->tokensOf($sentTexts);
        $quote = $this->prices->priceOf($connection->getProvider()->getCode(), $connection->getModel());
        $policy = $this->settings->atLimit();
        $budget = $this->settings->budgetNano();
        $warns = $this->settings->warnsAt80();
        if ($quote === null || $budget === null || !$policy->reserves()) {
            return $this->tickets->create($month, $estimate, $policy, $warns, $budget, $quote);
        }
        $reservation = $this->budget->reserve(
            $month,
            $this->costs->reservation($quote, $estimate, max(0, $outputCap)),
            $budget
        );

        return $this->tickets->create(
            $month,
            $estimate,
            $policy,
            $warns,
            $budget,
            $quote,
            $reservation,
            $reservation === null
        );
    }

    /**
     * Tell the admin that a refused call paused the features, once a month
     *
     * @param SpendTicketInterface $ticket
     * @return void
     * @throws InvalidRequestException when the ticket's month is not one
     * @throws LocalizedException when the stored money cannot be reached or the notice cannot be written
     */
    public function noticeRefusal(SpendTicketInterface $ticket): void
    {
        $this->notices->budgetUsedUp($ticket->getMonth(), $ticket->getPolicy());
    }

    /**
     * Give back what a call reserved when it is not sent after all
     *
     * @param SpendTicketInterface $ticket
     * @return void
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function release(SpendTicketInterface $ticket): void
    {
        $reservation = $ticket->getReservationId();
        if ($reservation !== null) {
            $this->budget->release($reservation);
        }
    }

    /**
     * What a call that ended cost, at the price it was opened with
     *
     * @param SpendTicketInterface $ticket
     * @param Outcome $outcome
     * @param UsageInterface $usage
     * @return CostInterface
     */
    public function costOf(SpendTicketInterface $ticket, Outcome $outcome, UsageInterface $usage): CostInterface
    {
        return $this->costs->of($ticket->getQuote(), $outcome, $usage, $ticket->getEstimatedInputTokens());
    }

    /**
     * Put a call's cost on the month in place of its reservation, then send the notices its budget calls for
     *
     * An unpriced call changes nothing; a call that cost nothing and reserved nothing writes nothing.
     *
     * @param SpendTicketInterface $ticket
     * @param CostInterface $cost
     * @return void
     * @throws InvalidRequestException when the ticket's month is not one
     * @throws LocalizedException when the stored money cannot be reached or a notice cannot be written
     */
    public function settle(SpendTicketInterface $ticket, CostInterface $cost): void
    {
        $nano = $cost->getNano();
        $reservation = $ticket->getReservationId();
        if ($nano === null || ($nano === 0 && $reservation === null)) {
            return;
        }
        $spent = $this->budget->settle($reservation, $ticket->getMonth(), $nano);
        $budget = $ticket->getBudgetNano();
        if ($budget !== null) {
            $this->notices->afterSpend(
                $ticket->getMonth(),
                $spent,
                $budget,
                $ticket->getPolicy(),
                $ticket->warnsAt80()
            );
        }
    }

    /**
     * Whether the money budget pauses calls over a connection now
     *
     * It does when the policy is pause, a budget is set, the connection is priced and the month's spend and live
     * reservations have reached the budget. It only looks: it reserves nothing.
     *
     * @param ConnectionInterface $connection
     * @return bool
     * @throws InvalidDeclarationException when the provider's catalogue is declared wrong
     * @throws LocalizedException when the stored money cannot be reached
     */
    public function pauses(ConnectionInterface $connection): bool
    {
        $budget = $this->settings->budgetNano();
        if ($budget === null || !$this->settings->atLimit()->reserves()) {
            return false;
        }
        if ($this->prices->priceOf($connection->getProvider()->getCode(), $connection->getModel()) === null) {
            return false;
        }

        return $this->budget->spentThisMonth() >= $budget - $this->budget->reservedThisMonth();
    }
}
