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
 * A readable answer to a yes/no question: the probability of yes, 0–1; built through AnswerFactoryInterface
 */
class YesNoAnswer implements AnswerInterface
{
    /**
     * @param string $questionId
     * @param float $probability
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $questionId,
        private readonly float $probability
    ) {
        if (preg_match(QuestionInterface::ID_PATTERN, $questionId) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_QUESTION_ID,
                sprintf('A question id must match %s.', QuestionInterface::ID_PATTERN)
            );
        }
        if (is_nan($probability) || $probability < 0.0 || $probability > 1.0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROBABILITY,
                sprintf('The probability of yes for question "%s" must lie in 0-1.', $questionId)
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
        return [self::YES => $this->probability];
    }

    /**
     * @inheritDoc
     */
    public function isReadable(): bool
    {
        return true;
    }

    /**
     * @inheritDoc
     */
    public function probabilityOf(string $option): ?float
    {
        return $option === self::YES ? $this->probability : null;
    }

    /**
     * @inheritDoc
     */
    public function verdict(ThresholdsInterface $thresholds): Verdict
    {
        return $thresholds->verdictOf($this->probability);
    }

    /**
     * @inheritDoc
     */
    public function chosen(ThresholdsInterface $thresholds): ?string
    {
        return null;
    }
}
