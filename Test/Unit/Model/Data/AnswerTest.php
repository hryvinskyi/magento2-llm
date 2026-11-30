<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Answer\ChoiceAnswer;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\AnswerFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The three kinds of answer: yes/no, choice and unreadable
 */
class AnswerTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var AnswerFactory
     */
    private AnswerFactory $answers;
    /**
     * @var ThresholdsFactory
     */
    private ThresholdsFactory $thresholds;

    protected function setUp(): void
    {
        $this->answers = new AnswerFactory();
        $this->thresholds = new ThresholdsFactory();
    }

    #[DataProvider('yesNoVerdicts')]
    public function testAYesNoAnswerHasTheVerdictOfItsProbability(float $probability, Verdict $expected): void
    {
        $answer = $this->answers->yesNo('sample', $probability);

        self::assertSame($expected, $answer->verdict($this->thresholds->create(0.85, 0.15)));
    }

    public function testAYesNoAnswerHoldsTheSingleKeyYes(): void
    {
        $answer = $this->answers->yesNo('sample', 0.7);

        self::assertSame('sample', $answer->getQuestionId());
        self::assertSame(['yes' => 0.7], $answer->getProbabilities());
        self::assertSame(0.7, $answer->probabilityOf('yes'));
        self::assertNull($answer->probabilityOf('no'));
        self::assertTrue($answer->isReadable());
        self::assertNull($answer->chosen($this->thresholds->create(0.5, 0.1)));
    }

    public function testAChoiceChoosesTheOneOptionThatReachesYesAt(): void
    {
        $answer = $this->answers->choice('sample', ['first' => 0.9, 'second' => 0.05, 'third' => 0.05]);

        self::assertSame('first', $answer->chosen($this->thresholds->create(0.85, 0.15)));
        self::assertSame(Verdict::Uncertain, $answer->verdict($this->thresholds->create(0.85, 0.15)));
        self::assertSame(0.05, $answer->probabilityOf('second'));
        self::assertNull($answer->probabilityOf('absent'));
    }

    public function testAChoiceChoosesNothingWhenNoOptionReachesYesAt(): void
    {
        $answer = $this->answers->choice('sample', ['first' => 0.6, 'second' => 0.4]);

        self::assertNull($answer->chosen($this->thresholds->create(0.85, 0.15)));
    }

    public function testAChoiceChoosesNothingWhenTwoOptionsReachYesAt(): void
    {
        $answer = $this->answers->choice('sample', ['first' => 0.5, 'second' => 0.45, 'third' => 0.05]);

        self::assertNull($answer->chosen($this->thresholds->create(0.4, 0.1)));
    }

    public function testAChoiceTakesWholeNumbersAsProbabilities(): void
    {
        $answer = new ChoiceAnswer('sample', ['first' => 1, 'second' => 0]);

        self::assertSame(['first' => 1.0, 'second' => 0.0], $answer->getProbabilities());
    }

    public function testAnUnreadableAnswerIsUncertainAndChoosesNothing(): void
    {
        $answer = $this->answers->unreadable('sample');
        $thresholds = $this->thresholds->create(0.85, 0.15);

        self::assertSame('sample', $answer->getQuestionId());
        self::assertFalse($answer->isReadable());
        self::assertSame([], $answer->getProbabilities());
        self::assertNull($answer->probabilityOf('yes'));
        self::assertSame(Verdict::Uncertain, $answer->verdict($thresholds));
        self::assertNull($answer->chosen($thresholds));
    }

    #[DataProvider('outOfRange')]
    public function testAYesNoProbabilityOutsideZeroToOneIsACallersBug(float $probability): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROBABILITY,
            fn () => $this->answers->yesNo('sample', $probability)
        );
    }

    #[DataProvider('outOfRange')]
    public function testAChoiceProbabilityOutsideZeroToOneIsACallersBug(float $probability): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROBABILITY,
            fn () => $this->answers->choice('sample', ['first' => $probability])
        );
    }

    public function testAChoiceProbabilityThatIsNotANumberIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROBABILITY,
            static fn () => new ChoiceAnswer('sample', ['first' => '0.5'])
        );
    }

    #[DataProvider('invalidOptions')]
    public function testAnOptionOutsideTheGrammarIsRefused(int|string $option): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OPTION,
            static fn () => new ChoiceAnswer('sample', [$option => 0.5])
        );
    }

    public function testAChoiceAnswerHoldsOneToThirtyTwoProbabilities(): void
    {
        $tooMany = [];
        for ($i = 0; $i < 33; $i++) {
            $tooMany['option_' . $i] = 0.01;
        }

        self::assertRequestRefused(
            InvalidRequestException::REASON_PROBABILITY,
            fn () => $this->answers->choice('sample', [])
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROBABILITY,
            fn () => $this->answers->choice('sample', $tooMany)
        );
    }

    public function testEveryKindOfAnswerRefusesAQuestionIdOutsideTheGrammar(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTION_ID,
            fn () => $this->answers->yesNo('Bad id', 0.5)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTION_ID,
            fn () => $this->answers->choice('Bad id', ['first' => 0.5])
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTION_ID,
            fn () => $this->answers->unreadable('Bad id')
        );
    }

    /**
     * @return array<string, array{0: float, 1: Verdict}>
     */
    public static function yesNoVerdicts(): array
    {
        return [
            'at yesAt' => [0.85, Verdict::Yes],
            'just below yesAt' => [0.84, Verdict::Uncertain],
            'at noAt' => [0.15, Verdict::No],
            'just above noAt' => [0.16, Verdict::Uncertain],
        ];
    }

    /**
     * @return array<string, array{0: float}>
     */
    public static function outOfRange(): array
    {
        return ['above one' => [1.2], 'below zero' => [-0.01], 'not a number' => [NAN], 'infinite' => [INF]];
    }

    /**
     * @return array<string, array{0: int|string}>
     */
    public static function invalidOptions(): array
    {
        return ['upper case' => ['First'], 'numeric key' => [3], 'space' => ['first option']];
    }
}
