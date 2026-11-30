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
 * Creates the money side of a call
 */
interface SpendTicketFactoryInterface
{
    /**
     * The money side of a call as it was opened
     *
     * @param string $month `YYYY-MM`
     * @param int $estimatedInputTokens
     * @param AtLimitPolicy $policy
     * @param bool $warnsAt80
     * @param int|null $budgetNano
     * @param PriceQuoteInterface|null $quote
     * @param int|null $reservationId
     * @param bool $refused
     * @return SpendTicketInterface
     * @throws InvalidRequestException when a value breaks a rule of SpendTicketInterface
     */
    public function create(
        string $month,
        int $estimatedInputTokens,
        AtLimitPolicy $policy,
        bool $warnsAt80,
        ?int $budgetNano = null,
        ?PriceQuoteInterface $quote = null,
        ?int $reservationId = null,
        bool $refused = false
    ): SpendTicketInterface;
}
