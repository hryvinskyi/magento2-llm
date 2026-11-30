<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * A typed question, valid by construction; built through QuestionFactoryInterface
 */
class Question implements QuestionInterface
{
    /**
     * @var array<string, string>
     */
    private readonly array $criteria;

    /**
     * @param string $id
     * @param QuestionKind $kind
     * @param string $instructions
     * @param array<mixed> $criteria option code => criterion; empty for a yes/no question
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $id,
        private readonly QuestionKind $kind,
        private readonly string $instructions,
        array $criteria = []
    ) {
        if (preg_match(self::ID_PATTERN, $id) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_QUESTION_ID,
                sprintf('A question id must match %s.', self::ID_PATTERN)
            );
        }
        if (!$this->isText($instructions, self::MAX_INSTRUCTIONS_LENGTH)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INSTRUCTIONS,
                sprintf(
                    'The instructions of question "%s" must be 1-%d characters of UTF-8 text.',
                    $id,
                    self::MAX_INSTRUCTIONS_LENGTH
                )
            );
        }
        $this->criteria = $this->validCriteria($criteria);
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getKind(): QuestionKind
    {
        return $this->kind;
    }

    /**
     * @inheritDoc
     */
    public function getInstructions(): string
    {
        return $this->instructions;
    }

    /**
     * @inheritDoc
     */
    public function getCriteria(): array
    {
        return $this->criteria;
    }

    /**
     * The criteria: none for a yes/no question; for a choice, 2-32 options in the id grammar, each with a criterion
     *
     * @param array<mixed> $criteria
     * @return array<string, string>
     * @throws InvalidRequestException
     */
    private function validCriteria(array $criteria): array
    {
        if ($this->kind === QuestionKind::YesNo) {
            if ($criteria !== []) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_CRITERIA,
                    sprintf('Yes/no question "%s" takes no criteria.', $this->id)
                );
            }

            return [];
        }

        $count = count($criteria);
        if ($count < self::MIN_OPTIONS || $count > self::MAX_OPTIONS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CRITERIA,
                sprintf(
                    'Choice "%s" must offer %d-%d options, %d given.',
                    $this->id,
                    self::MIN_OPTIONS,
                    self::MAX_OPTIONS,
                    $count
                )
            );
        }
        $valid = [];
        foreach ($criteria as $option => $criterion) {
            if (!is_string($option) || preg_match(self::ID_PATTERN, $option) !== 1) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_OPTION,
                    sprintf('Every option code of choice "%s" must match %s.', $this->id, self::ID_PATTERN)
                );
            }
            if (!is_string($criterion) || !$this->isText($criterion, self::MAX_CRITERION_LENGTH)) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_CRITERIA,
                    sprintf(
                        'The criterion of option "%s" of choice "%s" must be 1-%d characters of UTF-8 text.',
                        $option,
                        $this->id,
                        self::MAX_CRITERION_LENGTH
                    )
                );
            }
            $valid[$option] = $criterion;
        }

        return $valid;
    }

    /**
     * Whether a text is valid UTF-8, not blank and at most the given number of characters long
     *
     * @param string $text
     * @param int $maxLength
     * @return bool
     */
    private function isText(string $text, int $maxLength): bool
    {
        return mb_check_encoding($text, 'UTF-8')
            && trim($text) !== ''
            && mb_strlen($text, 'UTF-8') <= $maxLength;
    }
}
