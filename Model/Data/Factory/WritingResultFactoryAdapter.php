<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterfaceFactory;

/**
 * Creates writing results through the factory Magento generates for WritingResultInterface.
 *
 * An unanswered result holds no text and no data. It carries the usage it is given, or the zero usage the container
 * configures for this adapter when it is given none.
 */
class WritingResultFactoryAdapter implements WritingResultFactoryInterface
{
    /**
     * @param WritingResultInterfaceFactory $resultFactory
     * @param UsageInterface $noUsage the usage of a call that answered nothing: no request, no token
     */
    public function __construct(
        private readonly WritingResultInterfaceFactory $resultFactory,
        private readonly UsageInterface $noUsage
    ) {
    }

    /**
     * @inheritDoc
     */
    public function answered(
        string $text,
        ?array $data,
        UsageInterface $usage,
        string $provider,
        string $model
    ): WritingResultInterface {
        $arguments = [
            'outcome' => Outcome::Answered,
            'usage' => $usage,
            'text' => $text,
            'provider' => $provider,
            'model' => $model,
        ];
        if ($data !== null) {
            $arguments['data'] = $data;
        }

        return $this->resultFactory->create($arguments);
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
    ): WritingResultInterface {
        return $this->resultFactory->create([
            'outcome' => $outcome,
            'usage' => $usage ?? $this->noUsage,
            'provider' => $provider,
            'model' => $model,
            'reason' => $reason,
        ]);
    }
}
