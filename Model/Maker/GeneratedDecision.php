<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;
use Hryvinskyi\Llm\Api\SchemaRulesInterface;
use Hryvinskyi\Llm\Model\Maker\Shape\QuestionShapes;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;

/**
 * Answers typed questions through a writing protocol: the writing model is asked for a JSON object of
 * probabilities, and the object is read back. The probabilities are then the writing model's own estimate, and
 * an answered result says so.
 *
 * Built over one writing protocol for one call, never registered in the protocol pool. It never sees more of the
 * credential than the connection it hands on, and builds no HTTP request: it only calls the writing protocol.
 *
 * - The request it writes: the instructions of DecisionPrompt, the state and the questions as one JSON document,
 *   and a schema with one member per question id — a number for a yes/no question, an object of one number per
 *   option for a choice — every member required, nothing else allowed.
 * - A schema holds at most SchemaRulesInterface::MAX_PROPERTIES properties (one per yes/no question, one plus its
 *   options per choice), so the questions are split, in order, into as many writing requests as that takes. A
 *   question too large for a schema of its own, or a part the writing request refuses, ends the call before
 *   anything is sent. Each writing request is one request of the call's usage. Its output cap is the writing
 *   default, lowered to the store's longest-answer setting when that is less; the setting is read once per call.
 * - Reading: a member that is a probability (or an object of one per offered option) gives a readable answer;
 *   anything else for that question gives an unreadable answer, and the other answers stand. An answer that is
 *   no JSON object at all is malformed. A writing that does not end answered ends the decision with its outcome,
 *   its reason when that is a code, and the usage spent so far.
 */
class GeneratedDecision implements DecisionProtocolInterface
{
    /**
     * @param WritingProtocolInterface $writing
     * @param DecisionPrompt $prompt
     * @param QuestionShapes $shapes
     * @param WritingRequestFactoryInterface $writingRequests
     * @param DecisionResultFactoryInterface $results
     * @param UsageFactoryInterface $usages
     * @param ReasonGrammar $reasons
     * @param CallLimitsInterface $callLimits
     */
    public function __construct(
        private readonly WritingProtocolInterface $writing,
        private readonly DecisionPrompt $prompt,
        private readonly QuestionShapes $shapes,
        private readonly WritingRequestFactoryInterface $writingRequests,
        private readonly DecisionResultFactoryInterface $results,
        private readonly UsageFactoryInterface $usages,
        private readonly ReasonGrammar $reasons,
        private readonly CallLimitsInterface $callLimits
    ) {
    }

    /**
     * @inheritDoc
     *
     * @throws CallNotSentException when the questions cannot be put into writing requests; nothing was sent
     */
    public function decide(
        ConnectionInterface $connection,
        DecisionRequestInterface $request,
        ThresholdsInterface $thresholds
    ): DecisionResultInterface {
        $parts = $this->parts($request->getQuestions());
        $cap = min(WritingRequestInterface::DEFAULT_MAX_OUTPUT_TOKENS, $this->callLimits->outputCeiling());
        $writings = array_map(
            fn (array $questions): WritingRequestInterface => $this->writingRequest($request, $questions, $cap),
            $parts
        );
        $provider = $connection->getProvider()->getCode();
        $model = '';
        $spent = [];
        $answers = [];
        foreach ($writings as $index => $writing) {
            $result = $this->writing->write($connection, $writing);
            $spent[] = $result->getUsage();
            $model = $model !== '' ? $model : $this->modelOf($result, $connection);
            if (!$result->getOutcome()->isAnswered()) {
                return $this->results->unanswered(
                    $result->getOutcome(),
                    $thresholds,
                    $provider,
                    $model,
                    $this->sum($spent),
                    $this->reasons->codeOrEmpty($result->getReason())
                );
            }
            $data = $this->dataOf($result);
            if ($data === null) {
                return $this->results->unanswered(
                    Outcome::Malformed,
                    $thresholds,
                    $provider,
                    $model,
                    $this->sum($spent)
                );
            }
            $answers += $this->answersOf($parts[$index], $data);
        }

        return $this->results->answered($request, $answers, $thresholds, $this->sum($spent), $provider, $model, true);
    }

    /**
     * The questions split, in order, into parts whose schemas fit
     *
     * @param list<QuestionInterface> $questions
     * @return list<list<QuestionInterface>>
     * @throws CallNotSentException
     */
    private function parts(array $questions): array
    {
        $parts = [];
        $part = [];
        $properties = 0;
        foreach ($questions as $question) {
            $needed = $this->shapes->of($question)->properties($question);
            if ($needed > SchemaRulesInterface::MAX_PROPERTIES) {
                throw new CallNotSentException(
                    CoreReasonInterface::TOO_MANY_OPTIONS,
                    sprintf(
                        'Question "%s" needs %d schema properties; a schema holds at most %d.',
                        $question->getId(),
                        $needed,
                        SchemaRulesInterface::MAX_PROPERTIES
                    )
                );
            }
            if ($part !== [] && $properties + $needed > SchemaRulesInterface::MAX_PROPERTIES) {
                $parts[] = $part;
                $part = [];
                $properties = 0;
            }
            $part[] = $question;
            $properties += $needed;
        }
        if ($part !== []) {
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * The writing request that asks one part of the questions
     *
     * @param DecisionRequestInterface $request
     * @param list<QuestionInterface> $questions
     * @param int $maxOutputTokens
     * @return WritingRequestInterface
     * @throws CallNotSentException
     */
    private function writingRequest(
        DecisionRequestInterface $request,
        array $questions,
        int $maxOutputTokens
    ): WritingRequestInterface {
        $properties = [];
        foreach ($questions as $question) {
            $properties[$question->getId()] = $this->shapes->of($question)->schema($question);
        }
        try {
            return $this->writingRequests->create(
                $this->prompt->instructions(),
                $this->prompt->input($request, $questions),
                [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => array_keys($properties),
                    'additionalProperties' => false,
                ],
                $maxOutputTokens
            );
        } catch (InvalidRequestException $exception) {
            throw new CallNotSentException(
                CoreReasonInterface::INPUT,
                'The questions cannot be asked of a writing model: ' . $exception->getMessage(),
                $exception
            );
        } catch (\JsonException $exception) {
            throw new CallNotSentException(
                CoreReasonInterface::INPUT,
                'The questions cannot be written as JSON for a writing model.',
                $exception
            );
        }
    }

    /**
     * The answers of one part, read from the object the model wrote
     *
     * @param list<QuestionInterface> $questions
     * @param array<mixed> $data
     * @return array<string, AnswerInterface>
     */
    private function answersOf(array $questions, array $data): array
    {
        $answers = [];
        foreach ($questions as $question) {
            $answers[$question->getId()] = $this->shapes->of($question)->read(
                $question,
                $data[$question->getId()] ?? null
            );
        }

        return $answers;
    }

    /**
     * The JSON object a writing answered with: its checked data, else its text decoded; null when it is none
     *
     * @param WritingResultInterface $result
     * @return array<mixed>|null
     */
    private function dataOf(WritingResultInterface $result): ?array
    {
        $data = $result->getData();
        if ($data !== null) {
            return $data;
        }
        $decoded = json_decode($result->getText(), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * The model a writing names, when it is a model name; the connection's otherwise
     *
     * @param WritingResultInterface $result
     * @param ConnectionInterface $connection
     * @return string
     */
    private function modelOf(WritingResultInterface $result, ConnectionInterface $connection): string
    {
        $model = $result->getModel();

        return preg_match(ProviderInterface::MODEL_PATTERN, $model) === 1 ? $model : $connection->getModel();
    }

    /**
     * What the writing requests spent together
     *
     * @param list<UsageInterface> $spent
     * @return UsageInterface
     */
    private function sum(array $spent): UsageInterface
    {
        $input = 0;
        $output = 0;
        $requests = 0;
        foreach ($spent as $usage) {
            $input += $usage->getInputTokens();
            $output += $usage->getOutputTokens();
            $requests += $usage->getRequests();
        }

        return $this->usages->create($input, $output, $requests);
    }
}
