<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\SpendTicket;
use Hryvinskyi\Llm\Model\Money\SpendTicketFactoryInterface;
use Hryvinskyi\Llm\Model\Money\SpendTicketInterface;

/**
 * Builds real spend tickets without the object manager
 */
class SpendTicketFactory implements SpendTicketFactoryInterface
{
    public function create(
        string $month,
        int $estimatedInputTokens,
        AtLimitPolicy $policy,
        bool $warnsAt80,
        ?int $budgetNano = null,
        ?PriceQuoteInterface $quote = null,
        ?int $reservationId = null,
        bool $refused = false
    ): SpendTicketInterface {
        return new SpendTicket(
            $month,
            $estimatedInputTokens,
            $policy,
            $warnsAt80,
            $refused,
            $budgetNano,
            $reservationId,
            $quote
        );
    }
}
