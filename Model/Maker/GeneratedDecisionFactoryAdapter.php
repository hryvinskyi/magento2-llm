<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;

/**
 * Creates the core's decision through a writing protocol with the factory Magento generates for GeneratedDecision
 */
class GeneratedDecisionFactoryAdapter implements GeneratedDecisionFactoryInterface
{
    /**
     * @param GeneratedDecisionFactory $generatedDecisionFactory
     */
    public function __construct(
        private readonly GeneratedDecisionFactory $generatedDecisionFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function over(WritingProtocolInterface $writing): DecisionProtocolInterface
    {
        return $this->generatedDecisionFactory->create(['writing' => $writing]);
    }
}
