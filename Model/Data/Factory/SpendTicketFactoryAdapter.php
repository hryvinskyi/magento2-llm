<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\SpendTicketFactoryInterface;
use Hryvinskyi\Llm\Model\Money\SpendTicketInterface;
use Hryvinskyi\Llm\Model\Money\SpendTicketInterfaceFactory;

/**
 * Creates the money side of a call through the factory Magento generates for SpendTicketInterface.
 *
 * What is not known (no budget, no price, no reservation) is left out rather than passed as null, as for every
 * nullable parameter of a value the container builds.
 */
class SpendTicketFactoryAdapter implements SpendTicketFactoryInterface
{
    /**
     * @param SpendTicketInterfaceFactory $ticketFactory
     */
    public function __construct(
        private readonly SpendTicketInterfaceFactory $ticketFactory
    ) {
    }

    /**
     * @inheritDoc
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
    ): SpendTicketInterface {
        $arguments = [
            'month' => $month,
            'estimatedInputTokens' => $estimatedInputTokens,
            'policy' => $policy,
            'warnsAt80' => $warnsAt80,
            'refused' => $refused,
        ];
        if ($budgetNano !== null) {
            $arguments['budgetNano'] = $budgetNano;
        }
        if ($reservationId !== null) {
            $arguments['reservationId'] = $reservationId;
        }
        if ($quote !== null) {
            $arguments['quote'] = $quote;
        }

        return $this->ticketFactory->create($arguments);
    }
}
