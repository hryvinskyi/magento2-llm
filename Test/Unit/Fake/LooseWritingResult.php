<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;

/**
 * A writing result an adapter could hand back that holds whatever it was given: it checks nothing
 */
class LooseWritingResult implements WritingResultInterface
{
    /**
     * @param Outcome $outcome
     * @param UsageInterface $usage
     * @param string $text
     * @param array<string, mixed>|null $data
     * @param string $provider
     * @param string $model
     * @param string $reason
     */
    public function __construct(
        private readonly Outcome $outcome,
        private readonly UsageInterface $usage,
        private readonly string $text = '',
        private readonly ?array $data = null,
        private readonly string $provider = 'test_provider',
        private readonly string $model = 'test-model',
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

    public function getText(): string
    {
        return $this->text;
    }

    public function getData(): ?array
    {
        return $this->data;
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
