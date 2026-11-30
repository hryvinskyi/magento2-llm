<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Typed questions about one text, valid by construction; built through DecisionRequestFactoryInterface
 */
class DecisionRequest implements DecisionRequestInterface
{
    /**
     * @var list<QuestionInterface>
     */
    private readonly array $questions;

    /**
     * @param string $state
     * @param array<mixed> $questions
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $state,
        array $questions
    ) {
        if (!mb_check_encoding($state, 'UTF-8') || trim($state) === '' || strlen($state) > self::MAX_STATE_BYTES) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_STATE,
                sprintf('The state must be UTF-8 text of 1-%d bytes, not blank.', self::MAX_STATE_BYTES)
            );
        }
        $this->questions = $this->validQuestions($questions);
    }

    /**
     * @inheritDoc
     */
    public function getState(): string
    {
        return $this->state;
    }

    /**
     * @inheritDoc
     */
    public function getQuestions(): array
    {
        return $this->questions;
    }

    /**
     * A list of 1-64 questions with unique ids
     *
     * @param array<mixed> $questions
     * @return list<QuestionInterface>
     * @throws InvalidRequestException
     */
    private function validQuestions(array $questions): array
    {
        $count = count($questions);
        if (!array_is_list($questions) || $count < 1 || $count > self::MAX_QUESTIONS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_QUESTIONS,
                sprintf('A decision request asks a list of 1-%d questions, %d given.', self::MAX_QUESTIONS, $count)
            );
        }
        $seen = [];
        $valid = [];
        foreach ($questions as $question) {
            if (!$question instanceof QuestionInterface) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_QUESTIONS,
                    'Every question of a decision request implements QuestionInterface.'
                );
            }
            $id = $question->getId();
            if (isset($seen[$id])) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_QUESTIONS,
                    sprintf('Question id "%s" is asked twice.', $id)
                );
            }
            $seen[$id] = true;
            $valid[] = $question;
        }

        return $valid;
    }
}
