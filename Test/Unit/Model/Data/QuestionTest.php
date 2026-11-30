<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Question;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\QuestionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class QuestionTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var QuestionFactory
     */
    private QuestionFactory $questions;

    protected function setUp(): void
    {
        $this->questions = new QuestionFactory();
    }

    public function testAYesNoQuestionHasNoCriteria(): void
    {
        $question = $this->questions->yesNo('is_tracking', 'Does the name belong to a tracker?');

        self::assertSame('is_tracking', $question->getId());
        self::assertSame(QuestionKind::YesNo, $question->getKind());
        self::assertSame('Does the name belong to a tracker?', $question->getInstructions());
        self::assertSame([], $question->getCriteria());
    }

    public function testAChoiceKeepsItsCriteria(): void
    {
        $criteria = ['first_option' => 'When the first applies.', 'second' => 'When the second applies.'];

        $question = $this->questions->choice('sample_choice', 'Which option applies?', $criteria);

        self::assertSame(QuestionKind::Choice, $question->getKind());
        self::assertSame($criteria, $question->getCriteria());
    }

    public function testInstructionsOfTheMaximumLengthAreAccepted(): void
    {
        $question = $this->questions->yesNo('long', str_repeat('é', 2000));

        self::assertSame(2000, mb_strlen($question->getInstructions()));
    }

    #[DataProvider('invalidIds')]
    public function testAnIdOutsideTheGrammarIsRefused(string $id): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_QUESTION_ID,
            fn () => $this->questions->yesNo($id, 'Question?')
        );
    }

    #[DataProvider('invalidInstructions')]
    public function testInstructionsMustBeOneToTwoThousandCharactersOfText(string $instructions): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_INSTRUCTIONS,
            fn () => $this->questions->yesNo('sample', $instructions)
        );
    }

    public function testAYesNoQuestionWithCriteriaIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_CRITERIA,
            fn () => new Question('sample', QuestionKind::YesNo, 'Question?', ['a' => 'b'])
        );
    }

    #[DataProvider('invalidOptionCounts')]
    public function testAChoiceOffersTwoToThirtyTwoOptions(int $count): void
    {
        $criteria = [];
        for ($i = 0; $i < $count; $i++) {
            $criteria['option_' . $i] = 'Criterion ' . $i;
        }

        self::assertRequestRefused(
            InvalidRequestException::REASON_CRITERIA,
            fn () => $this->questions->choice('sample', 'Which?', $criteria)
        );
    }

    public function testAChoiceOfThirtyTwoOptionsIsAccepted(): void
    {
        $criteria = [];
        for ($i = 0; $i < 32; $i++) {
            $criteria['option_' . $i] = 'Criterion ' . $i;
        }

        self::assertCount(32, $this->questions->choice('sample', 'Which?', $criteria)->getCriteria());
    }

    #[DataProvider('invalidOptionCodes')]
    public function testAnOptionCodeOutsideTheGrammarIsRefused(int|string $option): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OPTION,
            fn () => new Question('sample', QuestionKind::Choice, 'Which?', [$option => 'One.', 'other' => 'Two.'])
        );
    }

    #[DataProvider('invalidCriteria')]
    public function testACriterionMustBeText(mixed $criterion): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_CRITERIA,
            fn () => new Question('sample', QuestionKind::Choice, 'Which?', ['first' => $criterion, 'other' => 'Two.'])
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidIds(): array
    {
        return [
            'empty' => [''],
            'upper case' => ['Sample'],
            'leading digit' => ['1sample'],
            'leading underscore' => ['_sample'],
            'hyphen' => ['sample-id'],
            'space' => ['sample id'],
            'trailing newline' => ["sample\n"],
            '65 characters' => ['a' . str_repeat('b', 64)],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidInstructions(): array
    {
        return [
            'empty' => [''],
            'blank' => ["  \n\t"],
            '2001 characters' => [str_repeat('a', 2001)],
            'invalid UTF-8' => ["Question \xC3\x28?"],
        ];
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidOptionCounts(): array
    {
        return ['none' => [0], 'one' => [1], 'thirty-three' => [33]];
    }

    /**
     * @return array<string, array{0: int|string}>
     */
    public static function invalidOptionCodes(): array
    {
        return ['upper case' => ['First'], 'numeric' => [7], 'hyphen' => ['first-one']];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidCriteria(): array
    {
        return ['empty' => [''], 'blank' => ['   '], 'not a string' => [12], 'too long' => [str_repeat('a', 2001)]];
    }
}
