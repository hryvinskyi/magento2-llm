<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates answers.
 *
 * The readable constructors refuse a probability outside 0–1 and an option outside the option grammar: handing
 * them one is a caller's bug. A protocol adapter checks what a provider sent and asks for `unreadable()` for
 * whatever it cannot use.
 *
 * @api
 */
interface AnswerFactoryInterface
{
    /**
     * A readable answer to a yes/no question
     *
     * @param string $questionId
     * @param float $probability the probability of yes, 0–1
     * @return AnswerInterface
     * @throws InvalidRequestException
     */
    public function yesNo(string $questionId, float $probability): AnswerInterface;

    /**
     * A readable answer to a choice
     *
     * @param string $questionId
     * @param array<string,float> $probabilities option code => probability, 0–1 each; at least one, at most 32
     * @return AnswerInterface
     * @throws InvalidRequestException
     */
    public function choice(string $questionId, array $probabilities): AnswerInterface;

    /**
     * An answer the provider gave and that cannot be read: uncertain, and the call's other answers stand
     *
     * @param string $questionId
     * @return AnswerInterface
     * @throws InvalidRequestException when the question id breaks its grammar
     */
    public function unreadable(string $questionId): AnswerInterface;
}
