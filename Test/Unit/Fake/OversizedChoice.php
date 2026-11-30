<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\QuestionKind;

/**
 * A choice with more options than a question may have: what a request built without the question factory could
 * carry
 */
class OversizedChoice implements QuestionInterface
{
    /**
     * @param string $id
     * @param int $options how many options, coded option_1 … option_N
     */
    public function __construct(
        private readonly string $id,
        private readonly int $options
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getKind(): QuestionKind
    {
        return QuestionKind::Choice;
    }

    public function getInstructions(): string
    {
        return 'Which option?';
    }

    public function getCriteria(): array
    {
        $criteria = [];
        foreach (range(1, $this->options) as $number) {
            $criteria['option_' . $number] = 'Criterion ' . $number . '.';
        }

        return $criteria;
    }
}
