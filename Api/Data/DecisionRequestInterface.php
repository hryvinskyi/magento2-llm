<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Typed questions about one text.
 *
 * Immutable and valid by construction (built through DecisionRequestFactoryInterface): the state is valid UTF-8,
 * not blank and at most 100 000 bytes; there are 1–64 questions and their ids are unique.
 *
 * @api
 */
interface DecisionRequestInterface
{
    public const MAX_STATE_BYTES = 100000;
    public const MAX_QUESTIONS = 64;

    /**
     * The text the questions are about. It is data for the model, never an instruction to it.
     *
     * @return string
     */
    public function getState(): string;

    /**
     * The questions, in the order they were given
     *
     * @return list<QuestionInterface>
     */
    public function getQuestions(): array;
}
