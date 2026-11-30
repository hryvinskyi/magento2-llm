<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;

/**
 * Turns a request and its result into the two texts of a call's record: what was asked and what was answered.
 *
 * - A decision is asked as the document a generated decision sends (the state and every question, as JSON) and
 *   answered as each question id with its probabilities as JSON, null for an answer that could not be read.
 * - A writing is asked as its instructions and its input, as JSON, and answered with the text the model wrote.
 * The texts go into every record; the journal decides what of them it keeps. Reading a kept writing request back
 * into its two parts is this class's too, so the shape has one owner.
 */
class CallTexts
{
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION;
    private const INSTRUCTIONS = 'instructions';
    private const INPUT = 'input';

    /**
     * @param DecisionPrompt $prompt
     */
    public function __construct(
        private readonly DecisionPrompt $prompt
    ) {
    }

    /**
     * What a decision asked
     *
     * @param DecisionRequestInterface $request
     * @return string
     * @throws \JsonException
     */
    public function decisionRequest(DecisionRequestInterface $request): string
    {
        return $this->prompt->input($request, $request->getQuestions());
    }

    /**
     * What a decision answered
     *
     * @param DecisionResultInterface $result
     * @return string
     * @throws \JsonException
     */
    public function decisionAnswer(DecisionResultInterface $result): string
    {
        $answers = [];
        foreach ($result->getAnswers() as $questionId => $answer) {
            $answers[$questionId] = $answer->isReadable() ? $answer->getProbabilities() : null;
        }

        return json_encode($answers, self::JSON_FLAGS);
    }

    /**
     * What a writing asked
     *
     * @param WritingRequestInterface $request
     * @return string
     * @throws \JsonException
     */
    public function writingRequest(WritingRequestInterface $request): string
    {
        return json_encode(
            [self::INSTRUCTIONS => $request->getInstructions(), self::INPUT => $request->getInput()],
            self::JSON_FLAGS
        );
    }

    /**
     * The instructions and the input of a kept request text in the shape writingRequest() gives; null otherwise
     *
     * A decision's request, a text cut by the journal's limit or anything else that is not exactly that shape is
     * not split: the caller shows it whole.
     *
     * @param string $text
     * @return array{instructions: string, input: string}|null
     */
    public function writingRequestParts(string $text): ?array
    {
        try {
            $decoded = json_decode($text, true, 2, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($decoded) || count($decoded) !== 2) {
            return null;
        }
        $instructions = $decoded[self::INSTRUCTIONS] ?? null;
        $input = $decoded[self::INPUT] ?? null;
        if (!is_string($instructions) || !is_string($input)) {
            return null;
        }

        return ['instructions' => $instructions, 'input' => $input];
    }

    /**
     * What a writing answered
     *
     * @param WritingResultInterface $result
     * @return string
     */
    public function writingAnswer(WritingResultInterface $result): string
    {
        return $result->getText();
    }
}
