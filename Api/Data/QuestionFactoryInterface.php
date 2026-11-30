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
 * Creates questions
 *
 * @api
 */
interface QuestionFactoryInterface
{
    /**
     * A question answered yes or no
     *
     * @param string $id
     * @param string $instructions
     * @return QuestionInterface
     * @throws InvalidRequestException when a value breaks the rules QuestionInterface states
     */
    public function yesNo(string $id, string $instructions): QuestionInterface;

    /**
     * A question answered by choosing one option
     *
     * @param string $id
     * @param string $instructions
     * @param array<string,string> $criteria option code => what makes that option true
     * @return QuestionInterface
     * @throws InvalidRequestException when a value breaks the rules QuestionInterface states
     */
    public function choice(string $id, string $instructions, array $criteria): QuestionInterface;
}
