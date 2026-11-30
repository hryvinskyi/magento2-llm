<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;

/**
 * Creates decision results through the factory Magento generates for DecisionResultInterface.
 *
 * An unanswered result leaves the request out rather than passing null: the compiled object manager reads a
 * null handed to a class-typed parameter as "not given" and injects an instance. It carries the usage it is
 * given, or the zero usage the container configures for this adapter when it is given none.
 */
class DecisionResultFactoryAdapter implements DecisionResultFactoryInterface
{
    /**
     * @param DecisionResultInterfaceFactory $resultFactory
     * @param UsageInterface $noUsage the usage of a call that answered nothing: no request, no token
     */
    public function __construct(
        private readonly DecisionResultInterfaceFactory $resultFactory,
        private readonly UsageInterface $noUsage
    ) {
    }

    /**
     * @inheritDoc
     */
    public function answered(
        DecisionRequestInterface $request,
        array $answers,
        ThresholdsInterface $thresholds,
        UsageInterface $usage,
        string $provider,
        string $model,
        bool $estimated
    ): DecisionResultInterface {
        return $this->resultFactory->create([
            'outcome' => Outcome::Answered,
            'thresholds' => $thresholds,
            'usage' => $usage,
            'answers' => $answers,
            'provider' => $provider,
            'model' => $model,
            'estimated' => $estimated,
            'request' => $request,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function unanswered(
        Outcome $outcome,
        ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): DecisionResultInterface {
        return $this->resultFactory->create([
            'outcome' => $outcome,
            'thresholds' => $thresholds,
            'usage' => $usage ?? $this->noUsage,
            'provider' => $provider,
            'model' => $model,
            'reason' => $reason,
        ]);
    }
}
