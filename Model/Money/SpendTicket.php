<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * The money side of one call, valid by construction; built through SpendTicketFactoryInterface.
 *
 * What is not known comes last and defaults to null, so the factory adapter leaves it out.
 */
class SpendTicket implements SpendTicketInterface
{
    /**
     * @param string $month
     * @param int $estimatedInputTokens
     * @param AtLimitPolicy $policy
     * @param bool $warnsAt80
     * @param bool $refused
     * @param int|null $budgetNano
     * @param int|null $reservationId
     * @param PriceQuoteInterface|null $quote
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $month,
        private readonly int $estimatedInputTokens,
        private readonly AtLimitPolicy $policy,
        private readonly bool $warnsAt80 = false,
        private readonly bool $refused = false,
        private readonly ?int $budgetNano = null,
        private readonly ?int $reservationId = null,
        private readonly ?PriceQuoteInterface $quote = null
    ) {
        if ($estimatedInputTokens < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_AMOUNT,
                'The estimated input of a call is 0 or more tokens.'
            );
        }
        if (($refused || $reservationId !== null) && ($quote === null || $budgetNano === null)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_AMOUNT,
                'Only a priced call held to a budget reserves or is refused.'
            );
        }
        if ($refused && $reservationId !== null) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_AMOUNT,
                'A refused call holds no reservation.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getMonth(): string
    {
        return $this->month;
    }

    /**
     * @inheritDoc
     */
    public function getQuote(): ?PriceQuoteInterface
    {
        return $this->quote;
    }

    /**
     * @inheritDoc
     */
    public function getEstimatedInputTokens(): int
    {
        return $this->estimatedInputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getBudgetNano(): ?int
    {
        return $this->budgetNano;
    }

    /**
     * @inheritDoc
     */
    public function getPolicy(): AtLimitPolicy
    {
        return $this->policy;
    }

    /**
     * @inheritDoc
     */
    public function warnsAt80(): bool
    {
        return $this->warnsAt80;
    }

    /**
     * @inheritDoc
     */
    public function getReservationId(): ?int
    {
        return $this->reservationId;
    }

    /**
     * @inheritDoc
     */
    public function isRefused(): bool
    {
        return $this->refused;
    }
}
