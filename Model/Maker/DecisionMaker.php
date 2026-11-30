<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\DecisionMakerInterface;

/**
 * Asks typed questions for a decision feature through the flow every call runs through, with the decision's part
 * of a call
 */
class DecisionMaker implements DecisionMakerInterface
{
    /**
     * @param CallFlow $flow
     * @param AbilityCallInterface<DecisionRequestInterface,DecisionResultInterface> $decision
     */
    public function __construct(
        private readonly CallFlow $flow,
        private readonly AbilityCallInterface $decision
    ) {
    }

    /**
     * @inheritDoc
     */
    public function decide(
        string $featureKey,
        DecisionRequestInterface $request,
        ?CallContextInterface $context = null
    ): DecisionResultInterface {
        return $this->flow->run($featureKey, $request, $this->decision, $context);
    }
}
