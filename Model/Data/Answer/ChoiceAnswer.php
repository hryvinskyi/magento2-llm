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
 * A readable answer to a choice: 1–32 options in the option grammar, a probability of 0–1 each; built through
 * AnswerFactoryInterface
 */
class ChoiceAnswer implements AnswerInterface
{
    /**
     * @var array<string, float>
     */
    private readonly array $probabilities;

    /**
     * @param string $questionId
     * @param array<mixed> $probabilities option code => probability
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $questionId,
        array $probabilities
    ) {
        if (preg_match(QuestionInterface::ID_PATTERN, $questionId) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_QUESTION_ID,
                sprintf('A question id must match %s.', QuestionInterface::ID_PATTERN)
            );
        }
        $this->probabilities = $this->validProbabilities($probabilities);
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
        return $this->probabilities;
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
        return $this->probabilities[$option] ?? null;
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
        $reaching = array_keys(array_filter(
            $this->probabilities,
            static fn (float $probability): bool => $thresholds->verdictOf($probability) === Verdict::Yes
        ));

        return count($reaching) === 1 ? $reaching[0] : null;
    }

    /**
     * 1-32 option codes in the option grammar, each with a probability of 0-1
     *
     * @param array<mixed> $probabilities
     * @return array<string, float>
     * @throws InvalidRequestException
     */
    private function validProbabilities(array $probabilities): array
    {
        $count = count($probabilities);
        if ($count < 1 || $count > self::MAX_OPTIONS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROBABILITY,
                sprintf(
                    'A choice answer to question "%s" holds 1-%d probabilities, %d given.',
                    $this->questionId,
                    self::MAX_OPTIONS,
                    $count
                )
            );
        }
        $valid = [];
        foreach ($probabilities as $option => $probability) {
            if (!is_string($option) || preg_match(QuestionInterface::ID_PATTERN, $option) !== 1) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_OPTION,
                    sprintf(
                        'Every option of the answer to question "%s" must match %s.',
                        $this->questionId,
                        QuestionInterface::ID_PATTERN
                    )
                );
            }
            if (!is_float($probability) && !is_int($probability)) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_PROBABILITY,
                    sprintf('Option "%s" of question "%s" needs a number.', $option, $this->questionId)
                );
            }
            $probability = (float) $probability;
            if (is_nan($probability) || $probability < 0.0 || $probability > 1.0) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_PROBABILITY,
                    sprintf('Option "%s" of question "%s" needs a probability in 0-1.', $option, $this->questionId)
                );
            }
            $valid[$option] = $probability;
        }

        return $valid;
    }
}
