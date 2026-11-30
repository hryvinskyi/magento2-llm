<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterfaceFactory;

/**
 * Creates decision requests through the factory Magento generates for DecisionRequestInterface
 */
class DecisionRequestFactoryAdapter implements DecisionRequestFactoryInterface
{
    /**
     * @param DecisionRequestInterfaceFactory $requestFactory
     */
    public function __construct(
        private readonly DecisionRequestInterfaceFactory $requestFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(string $state, array $questions): DecisionRequestInterface
    {
        return $this->requestFactory->create(['state' => $state, 'questions' => $questions]);
    }
}
