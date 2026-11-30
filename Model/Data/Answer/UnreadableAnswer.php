<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Answer;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * An answer the provider gave and that cannot be read: no probability, always uncertain, never a choice; built
 * through AnswerFactoryInterface
 */
class UnreadableAnswer implements AnswerInterface
{
    /**
     * @param string $questionId
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $questionId
    ) {
        if (preg_match(QuestionInterface::ID_PATTERN, $questionId) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_QUESTION_ID,
                sprintf('A question id must match %s.', QuestionInterface::ID_PATTERN)
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getQuestionId(): string
    {
        return $this->questionId;
    }

    /**
     * @inheritDoc
     */
    public function getProbabilities(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function isReadable(): bool
    {
        return false;
    }

    /**
     * @inheritDoc
     */
    public function probabilityOf(string $option): ?float
    {
        return null;
    }

    /**
     * @inheritDoc
     */
    public function verdict(ThresholdsInterface $thresholds): Verdict
    {
        return Verdict::Uncertain;
    }

    /**
     * @inheritDoc
     */
    public function chosen(ThresholdsInterface $thresholds): ?string
    {
        return null;
    }
}
