<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;

/**
 * A decision request that holds whatever questions it is given, more than a request may have included
 */
class LooseDecisionRequest implements DecisionRequestInterface
{
    /**
     * @param string $state
     * @param list<QuestionInterface> $questions
     */
    public function __construct(
        private readonly string $state,
        private readonly array $questions
    ) {
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function getQuestions(): array
    {
        return $this->questions;
    }
}
