<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * How a decision ended, valid by construction; built through DecisionResultFactoryInterface.
 *
 * The request is needed only for an answered result, to hold it to one answer per question asked. The parameter
 * comes last and defaults to null, so the factory adapter leaves it out of an unanswered result: the compiled
 * object manager reads a null it is handed for a class-typed parameter as "not given" and injects an instance.
 */
class DecisionResult implements DecisionResultInterface
{
    /**
     * @var array<string, AnswerInterface>
     */
    private readonly array $answers;

    /**
     * @param Outcome $outcome
     * @param ThresholdsInterface $thresholds
     * @param UsageInterface $usage
     * @param array<mixed> $answers question id => answer; empty unless answered
     * @param string $provider
     * @param string $model
     * @param bool $estimated
     * @param string $reason why it was not answered: empty or a code matching Outcome::REASON_PATTERN; empty when
     *     answered
     * @param DecisionRequestInterface|null $request the request that was sent; required when answered
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly Outcome $outcome,
        private readonly ThresholdsInterface $thresholds,
        private readonly UsageInterface $usage,
        array $answers = [],
        private readonly string $provider = '',
        private readonly string $model = '',
        private readonly bool $estimated = false,
        private readonly string $reason = '',
        ?DecisionRequestInterface $request = null
    ) {
        if ($provider !== '' && preg_match(ProviderInterface::CODE_PATTERN, $provider) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                sprintf('A provider code must be empty or match %s.', ProviderInterface::CODE_PATTERN)
            );
        }
        if ($model !== '' && preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MODEL,
                sprintf('A model name must be empty or match %s.', ProviderInterface::MODEL_PATTERN)
            );
        }
        $this->assertReason();
        $this->answers = $this->validAnswers($request, $answers);
    }

    /**
     * @inheritDoc
     */
    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    /**
     * @inheritDoc
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @inheritDoc
     */
    public function getAnswers(): array
    {
        return $this->answers;
    }

    /**
     * @inheritDoc
     */
    public function answer(string $questionId): ?AnswerInterface
    {
        return $this->answers[$questionId] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function getThresholds(): ThresholdsInterface
    {
        return $this->thresholds;
    }

    /**
     * @inheritDoc
     */
    public function isEstimated(): bool
    {
        return $this->estimated;
    }

    /**
     * @inheritDoc
     */
    public function getUsage(): UsageInterface
    {
        return $this->usage;
    }

    /**
     * @inheritDoc
     */
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * @inheritDoc
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * Refuse a reason outside the grammar, and any reason on an answered result
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertReason(): void
    {
        if ($this->reason !== '' && preg_match(Outcome::REASON_PATTERN, $this->reason) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                sprintf('A reason must be empty or a code matching %s.', Outcome::REASON_PATTERN)
            );
        }
        if ($this->reason !== '' && $this->outcome->isAnswered()) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                'An answered decision has no reason.'
            );
        }
    }

    /**
     * No answer unless answered; when answered, exactly one per question of the request, in the request's order
     *
     * @param DecisionRequestInterface|null $request
     * @param array<mixed> $answers
     * @return array<string, AnswerInterface>
     * @throws InvalidRequestException
     */
    private function validAnswers(?DecisionRequestInterface $request, array $answers): array
    {
        if (!$this->outcome->isAnswered()) {
            if ($answers !== []) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_ANSWERS,
                    sprintf('A decision that ended %s holds no answers.', $this->outcome->value)
                );
            }

            return [];
        }
        if ($request === null) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OUTCOME,
                'An answered decision is built with the request it answers.'
            );
        }
        if ($this->provider === '') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                'An answered decision names the provider that answered.'
            );
        }
        $valid = [];
        foreach ($request->getQuestions() as $question) {
            $id = $question->getId();
            $answer = $answers[$id] ?? null;
            if (!$answer instanceof AnswerInterface || $answer->getQuestionId() !== $id) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_ANSWERS,
                    sprintf('An answered decision holds an answer to question "%s" under its id.', $id)
                );
            }
            $this->assertFits($question, $answer);
            $valid[$id] = $answer;
        }
        if (count($answers) !== count($valid)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_ANSWERS,
                'An answered decision holds answers only to the questions that were asked.'
            );
        }

        return $valid;
    }

    /**
     * Refuse a readable answer that names an option its question did not offer
     *
     * @param QuestionInterface $question
     * @param AnswerInterface $answer
     * @return void
     * @throws InvalidRequestException
     */
    private function assertFits(QuestionInterface $question, AnswerInterface $answer): void
    {
        if (!$answer->isReadable()) {
            return;
        }
        $offered = $question->getKind() === QuestionKind::YesNo
            ? [AnswerInterface::YES => true]
            : $question->getCriteria();
        if (array_diff_key($answer->getProbabilities(), $offered) !== []) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OPTION,
                sprintf('The answer to question "%s" names an option the question did not offer.', $question->getId())
            );
        }
    }
}
