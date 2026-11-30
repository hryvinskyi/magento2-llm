<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker\Shape;

use Hryvinskyi\Llm\Api\Data\AnswerFactoryInterface;
use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;

/**
 * A yes/no question: one number, the probability of yes
 */
class YesNoShape implements QuestionShapeInterface
{
    /**
     * @param AnswerFactoryInterface $answers
     * @param Probability $probability
     */
    public function __construct(
        private readonly AnswerFactoryInterface $answers,
        private readonly Probability $probability
    ) {
    }

    /**
     * @inheritDoc
     */
    public function properties(QuestionInterface $question): int
    {
        return 1;
    }

    /**
     * @inheritDoc
     */
    public function schema(QuestionInterface $question): array
    {
        return ['type' => 'number'];
    }

    /**
     * @inheritDoc
     */
    public function read(QuestionInterface $question, mixed $value): AnswerInterface
    {
        $probability = $this->probability->of($value);

        return $probability === null
            ? $this->answers->unreadable($question->getId())
            : $this->answers->yesNo($question->getId(), $probability);
    }
}
