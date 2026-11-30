<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\DecisionRequest;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\QuestionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecisionRequestTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var QuestionFactory
     */
    private QuestionFactory $questions;
    /**
     * @var DecisionRequestFactory
     */
    private DecisionRequestFactory $requests;

    protected function setUp(): void
    {
        $this->questions = new QuestionFactory();
        $this->requests = new DecisionRequestFactory();
    }

    public function testItKeepsTheStateAndTheQuestionsInOrder(): void
    {
        $first = $this->questions->yesNo('first', 'First?');
        $second = $this->questions->choice('second', 'Second?', ['a' => 'A.', 'b' => 'B.']);

        $request = $this->requests->create('A text about something.', [$first, $second]);

        self::assertSame('A text about something.', $request->getState());
        self::assertSame([$first, $second], $request->getQuestions());
    }

    public function testAStateOfTheMaximumSizeIsAccepted(): void
    {
        $request = $this->requests->create(str_repeat('a', 100000), [$this->questions->yesNo('q', 'Q?')]);

        self::assertSame(100000, strlen($request->getState()));
    }

    public function testSixtyFourQuestionsAreAccepted(): void
    {
        self::assertCount(64, $this->requests->create('State.', $this->questionList(64))->getQuestions());
    }

    #[DataProvider('invalidStates')]
    public function testTheStateMustBeNonBlankUtf8OfAtMostOneHundredThousandBytes(string $state): void
    {
        $question = $this->questions->yesNo('q', 'Q?');

        self::assertRequestRefused(
            InvalidRequestException::REASON_STATE,
            fn () => $this->requests->create($state, [$question])
        );
    }

    #[DataProvider('invalidQuestionCounts')]
    public function testARequestAsksOneToSixtyFourQuestions(int $count): void
    {
        $questions = $this->questionList($count);

        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTIONS,
            fn () => $this->requests->create('State.', $questions)
        );
    }

    public function testAQuestionIdAskedTwiceIsRefused(): void
    {
        $questions = [$this->questions->yesNo('same', 'One?'), $this->questions->yesNo('same', 'Two?')];

        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTIONS,
            fn () => $this->requests->create('State.', $questions)
        );
    }

    public function testQuestionsMustBeAListOfQuestions(): void
    {
        $question = $this->questions->yesNo('q', 'Q?');

        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTIONS,
            static fn () => new DecisionRequest('State.', ['q' => $question])
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTIONS,
            static fn () => new DecisionRequest('State.', ['not a question'])
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidStates(): array
    {
        return [
            'empty' => [''],
            'blank' => ["\n  "],
            'one byte too many' => [str_repeat('a', 100001)],
            'invalid UTF-8' => ["text \xFF"],
        ];
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidQuestionCounts(): array
    {
        return ['none' => [0], 'sixty-five' => [65]];
    }

    /**
     * @param int $count
     * @return list<QuestionInterface>
     */
    private function questionList(int $count): array
    {
        $questions = [];
        for ($i = 0; $i < $count; $i++) {
            $questions[] = $this->questions->yesNo('question_' . $i, 'Question ' . $i . '?');
        }

        return $questions;
    }
}
