<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\AnswerFactoryInterface;
use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Model\Data\Answer\ChoiceAnswerFactory;
use Hryvinskyi\Llm\Model\Data\Answer\UnreadableAnswerFactory;
use Hryvinskyi\Llm\Model\Data\Answer\YesNoAnswerFactory;

/**
 * Creates answers through the factories Magento generates for the three kinds of answer
 */
class AnswerFactoryAdapter implements AnswerFactoryInterface
{
    /**
     * @param YesNoAnswerFactory $yesNoAnswerFactory
     * @param ChoiceAnswerFactory $choiceAnswerFactory
     * @param UnreadableAnswerFactory $unreadableAnswerFactory
     */
    public function __construct(
        private readonly YesNoAnswerFactory $yesNoAnswerFactory,
        private readonly ChoiceAnswerFactory $choiceAnswerFactory,
        private readonly UnreadableAnswerFactory $unreadableAnswerFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function yesNo(string $questionId, float $probability): AnswerInterface
    {
        return $this->yesNoAnswerFactory->create(['questionId' => $questionId, 'probability' => $probability]);
    }

    /**
     * @inheritDoc
     */
    public function choice(string $questionId, array $probabilities): AnswerInterface
    {
        return $this->choiceAnswerFactory->create(['questionId' => $questionId, 'probabilities' => $probabilities]);
    }

    /**
     * @inheritDoc
     */
    public function unreadable(string $questionId): AnswerInterface
    {
        return $this->unreadableAnswerFactory->create(['questionId' => $questionId]);
    }
}
