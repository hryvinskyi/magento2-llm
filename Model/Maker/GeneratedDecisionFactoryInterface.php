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
 * Creates the core's decision through a writing protocol, for one call
 */
interface GeneratedDecisionFactoryInterface
{
    /**
     * A decision protocol that asks the given writing protocol
     *
     * @param WritingProtocolInterface $writing
     * @return DecisionProtocolInterface
     */
    public function over(WritingProtocolInterface $writing): DecisionProtocolInterface;
}
