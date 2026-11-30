<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingInterfaceFactory;

/**
 * Creates endings through the factory Magento generates for ExchangeEndingInterface
 */
class ExchangeEndingFactoryAdapter implements ExchangeEndingFactoryInterface
{
    /**
     * @param ExchangeEndingInterfaceFactory $endingFactory
     */
    public function __construct(
        private readonly ExchangeEndingInterfaceFactory $endingFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(Outcome $outcome, string $reason): ExchangeEndingInterface
    {
        return $this->endingFactory->create([
            'outcome' => $outcome,
            'reason' => $reason,
        ]);
    }
}
