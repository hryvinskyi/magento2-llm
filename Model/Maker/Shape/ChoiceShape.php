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
 * A choice: an object with one number per offered option, the probability that the option's criterion is true.
 *
 * Every offered option must have a probability for the answer to be read; a member for an option that was not
 * offered is ignored, never read.
 */
class ChoiceShape implements QuestionShapeInterface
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
        return 1 + count($question->getCriteria());
    }

    /**
     * @inheritDoc
     */
    public function schema(QuestionInterface $question): array
    {
        $options = array_map('strval', array_keys($question->getCriteria()));

        return [
            'type' => 'object',
            'properties' => array_fill_keys($options, ['type' => 'number']),
            'required' => $options,
            'additionalProperties' => false,
        ];
    }

    /**
     * @inheritDoc
     */
    public function read(QuestionInterface $question, mixed $value): AnswerInterface
    {
        if (!is_array($value)) {
            return $this->answers->unreadable($question->getId());
        }
        $probabilities = [];
        foreach (array_keys($question->getCriteria()) as $option) {
            $probability = $this->probability->of($value[$option] ?? null);
            if ($probability === null) {
                return $this->answers->unreadable($question->getId());
            }
            $probabilities[(string) $option] = $probability;
        }

        return $this->answers->choice($question->getId(), $probabilities);
    }
}
