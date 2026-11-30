<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Model\Data\DecisionResult;
use Hryvinskyi\Llm\Model\Data\Usage;

/**
 * Builds real decision results without the object manager
 */
class DecisionResultFactory implements DecisionResultFactoryInterface
{
    public function answered(
        DecisionRequestInterface $request,
        array $answers,
        ThresholdsInterface $thresholds,
        UsageInterface $usage,
        string $provider,
        string $model,
        bool $estimated
    ): DecisionResultInterface {
        return new DecisionResult(
            Outcome::Answered,
            $thresholds,
            $usage,
            $answers,
            $provider,
            $model,
            $estimated,
            '',
            $request
        );
    }

    public function unanswered(
        Outcome $outcome,
        ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): DecisionResultInterface {
        return new DecisionResult(
            $outcome,
            $thresholds,
            $usage ?? new Usage(0, 0, 0),
            [],
            $provider,
            $model,
            false,
            $reason
        );
    }
}
