<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker\Shape;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;

/**
 * How one kind of question is asked of a writing model and read back: the part of the JSON schema it takes, how
 * many schema properties that part declares, and the answer read from what the model wrote for it.
 */
interface QuestionShapeInterface
{
    /**
     * The schema properties the question takes in the whole schema, its own included
     *
     * @param QuestionInterface $question
     * @return int
     */
    public function properties(QuestionInterface $question): int;

    /**
     * The schema of the question's member
     *
     * @param QuestionInterface $question
     * @return array<string, mixed>
     */
    public function schema(QuestionInterface $question): array;

    /**
     * The answer the model's value for the question gives: readable when every probability is a number from
     * 0 to 1, unreadable otherwise (a missing member arrives as null)
     *
     * @param QuestionInterface $question
     * @param mixed $value the decoded JSON value, untrusted
     * @return AnswerInterface
     */
    public function read(QuestionInterface $question, mixed $value): AnswerInterface;
}
