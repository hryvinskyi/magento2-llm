<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ConversationResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageInterface;

/**
 * Creates results through the generated factory, using zero usage for unsent turns.
 */
class ConversationResultFactoryAdapter implements ConversationResultFactoryInterface
{
    /**
     * @param ConversationResultInterfaceFactory $resultFactory
     * @param UsageInterface $noUsage
     */
    public function __construct(
        private readonly ConversationResultInterfaceFactory $resultFactory,
        private readonly UsageInterface $noUsage
    ) {
    }

    /**
     * @inheritDoc
     */
    public function answered(
        string $text,
        array $toolCalls,
        string $stopReason,
        UsageInterface $usage,
        string $provider,
        string $model,
        ?array $continuation = null
    ): ConversationResultInterface {
        return $this->resultFactory->create([
            'outcome' => Outcome::Answered,
            'usage' => $usage,
            'text' => $text,
            'stopReason' => $stopReason,
            'provider' => $provider,
            'model' => $model,
            'answer' => (object) ['toolCalls' => $toolCalls, 'continuation' => $continuation],
        ]);
    }

    /**
     * @inheritDoc
     */
    public function unanswered(
        Outcome $outcome,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): ConversationResultInterface {
        return $this->resultFactory->create([
            'outcome' => $outcome,
            'usage' => $usage ?? $this->noUsage,
            'provider' => $provider,
            'model' => $model,
            'reason' => $reason,
        ]);
    }
}
