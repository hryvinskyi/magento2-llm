<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The model's answer to one question.
 *
 * A readable yes/no answer holds the single key `yes`; a readable choice holds a probability per option code;
 * every probability lies in 0–1. An unreadable answer holds none: what a provider sent for that question was
 * missing, not a number, outside 0–1 or named an option that was not offered. Such an answer is uncertain, and
 * the other answers of the same call stand. A protocol adapter checks what it received and builds an unreadable
 * answer for what it cannot use; it never relies on the exception the readable constructors throw.
 *
 * @api
 */
interface AnswerInterface
{
    /**
     * The option a yes/no answer holds its probability under
     */
    public const YES = 'yes';

    /**
     * The most options a readable choice answer holds
     */
    public const MAX_OPTIONS = QuestionInterface::MAX_OPTIONS;

    /**
     * The id of the question this answers
     *
     * @return string
     */
    public function getQuestionId(): string;

    /**
     * Option code (`yes` for a yes/no question) => probability. Empty when the answer is unreadable.
     *
     * @return array<string, float>
     */
    public function getProbabilities(): array;

    /**
     * Whether the provider's answer to this question could be read
     *
     * @return bool
     */
    public function isReadable(): bool;

    /**
     * The probability of one option (`yes` for a yes/no question)
     *
     * Null when the answer has none for that option, and always for an unreadable answer.
     *
     * @param string $option
     * @return float|null
     */
    public function probabilityOf(string $option): ?float;

    /**
     * The verdict of a yes/no answer; uncertain for a choice and for an unreadable answer
     *
     * @param ThresholdsInterface $thresholds
     * @return Verdict
     */
    public function verdict(ThresholdsInterface $thresholds): Verdict;

    /**
     * The one option of a choice whose probability reaches yesAt.
     *
     * Null when no option does, when more than one does, for a yes/no answer and for an unreadable answer.
     *
     * @param ThresholdsInterface $thresholds
     * @return string|null
     */
    public function chosen(ThresholdsInterface $thresholds): ?string;
}
