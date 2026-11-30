<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * One typed question of a decision.
 *
 * Immutable and valid by construction (built through QuestionFactoryInterface):
 * - the id and every option code match ID_PATTERN;
 * - the instructions are 1–2000 characters of valid UTF-8, not blank;
 * - a yes/no question has no criteria; a choice has 2–32 options, each with a criterion of 1–2000 characters.
 *
 * @api
 */
interface QuestionInterface
{
    /**
     * Grammar of a question id and of an option code: a lower-case letter, then up to 63 lower-case letters,
     * digits or underscores
     */
    public const ID_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

    public const MAX_INSTRUCTIONS_LENGTH = 2000;
    public const MAX_CRITERION_LENGTH = 2000;
    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 32;

    /**
     * The question's id, unique within a request
     *
     * @return string
     */
    public function getId(): string;

    /**
     * Whether the question is answered yes or no, or by choosing an option
     *
     * @return QuestionKind
     */
    public function getKind(): QuestionKind;

    /**
     * What the model is asked, in plain words
     *
     * @return string
     */
    public function getInstructions(): string;

    /**
     * For a choice: option code => what makes that option true. Empty for a yes/no question.
     *
     * @return array<string, string>
     */
    public function getCriteria(): array;
}
