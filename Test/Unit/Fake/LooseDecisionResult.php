<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;

/**
 * A decision result an adapter could hand back that holds whatever it was given: it checks nothing
 */
class LooseDecisionResult implements DecisionResultInterface
{
    /**
     * @param Outcome $outcome
     * @param ThresholdsInterface $thresholds
     * @param UsageInterface $usage
     * @param array<string, AnswerInterface> $answers
     * @param string $provider
     * @param string $model
     * @param bool $estimated
     * @param string $reason
     */
    public function __construct(
        private readonly Outcome $outcome,
        private readonly ThresholdsInterface $thresholds,
        private readonly UsageInterface $usage,
        private readonly array $answers = [],
        private readonly string $provider = 'test_provider',
        private readonly string $model = 'test-model',
        private readonly bool $estimated = false,
        private readonly string $reason = ''
    ) {
    }

    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    public function getReason(): string
    {
        return $this->reason;
    }

    public function getAnswers(): array
    {
        return $this->answers;
    }

    public function answer(string $questionId): ?AnswerInterface
    {
        return $this->answers[$questionId] ?? null;
    }

    public function getThresholds(): ThresholdsInterface
    {
        return $this->thresholds;
    }

    public function isEstimated(): bool
    {
        return $this->estimated;
    }

    public function getUsage(): UsageInterface
    {
        return $this->usage;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function getModel(): string
    {
        return $this->model;
    }
}
