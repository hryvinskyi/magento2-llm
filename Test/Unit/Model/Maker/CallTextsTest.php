<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Model\Data\Answer\ChoiceAnswer;
use Hryvinskyi\Llm\Model\Data\Answer\UnreadableAnswer;
use Hryvinskyi\Llm\Model\Data\Answer\YesNoAnswer;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Maker\CallTexts;
use Hryvinskyi\Llm\Model\Maker\DecisionPrompt;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionResultFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\QuestionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingResultFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two texts a call's record carries
 */
class CallTextsTest extends TestCase
{
    public function testADecisionAnswerHoldsEachProbabilityAndNullForAnUnreadableAnswer(): void
    {
        $questions = new QuestionFactory();
        $request = (new DecisionRequestFactory())->create('A text.', [
            $questions->yesNo('is_complaint', 'Is it a complaint?'),
            $questions->yesNo('is_urgent', 'Is it urgent?'),
            $questions->choice('category', 'Which?', ['delivery' => 'Shipping.', 'quality' => 'Product.']),
        ]);
        $result = (new DecisionResultFactory())->answered(
            $request,
            [
                'is_complaint' => new YesNoAnswer('is_complaint', 1.0),
                'is_urgent' => new UnreadableAnswer('is_urgent'),
                'category' => new ChoiceAnswer('category', ['delivery' => 0.5, 'quality' => 0.0]),
            ],
            new Thresholds(0.85, 0.15),
            new Usage(1, 1, 1),
            'test_provider',
            'test-model',
            true
        );

        self::assertSame(
            '{"is_complaint":{"yes":1.0},"is_urgent":null,"category":{"delivery":0.5,"quality":0.0}}',
            self::texts()->decisionAnswer($result)
        );
    }

    public function testADecisionIsAskedAsTheDocumentAGeneratedDecisionSends(): void
    {
        $request = (new DecisionRequestFactory())->create('Ünïcode / "quoted"', [
            (new QuestionFactory())->yesNo('is_complaint', 'Is it a complaint?'),
        ]);

        self::assertSame(
            (new DecisionPrompt())->input($request, $request->getQuestions()),
            self::texts()->decisionRequest($request)
        );
        self::assertSame(
            '{"state":"Ünïcode / \"quoted\"","questions":[{"id":"is_complaint","kind":"yes_no",'
            . '"instructions":"Is it a complaint?"}]}',
            self::texts()->decisionRequest($request)
        );
    }

    public function testAWritingIsAskedAsItsInstructionsAndInputAndAnsweredWithItsText(): void
    {
        $request = (new WritingRequestFactory())->create('Translate.', 'Bonjour');
        $result = (new WritingResultFactory())->answered('Hello', null, new Usage(1, 1, 1), 'test_provider', 'm');

        self::assertSame('{"instructions":"Translate.","input":"Bonjour"}', self::texts()->writingRequest($request));
        self::assertSame('Hello', self::texts()->writingAnswer($result));
    }

    public function testAKeptWritingRequestIsSplitBackIntoItsInstructionsAndInput(): void
    {
        $request = (new WritingRequestFactory())->create("Translate into German.\nKeep it short.", 'Ünïcode "x" / y');

        self::assertSame(
            ['instructions' => "Translate into German.\nKeep it short.", 'input' => 'Ünïcode "x" / y'],
            self::texts()->writingRequestParts(self::texts()->writingRequest($request))
        );
    }

    /**
     * @param string $text
     */
    #[DataProvider('notAWritingRequest')]
    public function testAnythingElseIsNotSplit(string $text): void
    {
        self::assertNull(self::texts()->writingRequestParts($text));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notAWritingRequest(): array
    {
        return [
            'a text the journal cut' => ['{"instructions":"Translate.","input":"Bonjour, je voudrais…'],
            'a decision' => ['{"state":"The parcel arrived late.","questions":[]}'],
            'a third key' => ['{"instructions":"a","input":"b","schema":"c"}'],
            'a part that is no text' => ['{"instructions":"a","input":["b"]}'],
            'a list' => ['["a","b"]'],
            'plain text' => ['Translate this.'],
            'empty' => [''],
        ];
    }

    private static function texts(): CallTexts
    {
        return new CallTexts(new DecisionPrompt());
    }
}
