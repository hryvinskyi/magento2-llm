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
 * Creates decision requests
 *
 * @api
 */
interface DecisionRequestFactoryInterface
{
    /**
     * Typed questions about one text
     *
     * @param string $state
     * @param list<QuestionInterface> $questions
     * @return DecisionRequestInterface
     * @throws InvalidRequestException when a value breaks the rules DecisionRequestInterface states
     */
    public function create(string $state, array $questions): DecisionRequestInterface;
}
