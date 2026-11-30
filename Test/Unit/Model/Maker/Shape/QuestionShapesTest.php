<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker\Shape;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Maker\Shape\ChoiceShape;
use Hryvinskyi\Llm\Model\Maker\Shape\Probability;
use Hryvinskyi\Llm\Model\Maker\Shape\QuestionShapes;
use Hryvinskyi\Llm\Model\Maker\Shape\YesNoShape;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\AnswerFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\QuestionFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The two kinds of question as a writing model is asked them and as its answer is read back
 */
class QuestionShapesTest extends TestCase
{
    use AssertsRefusal;

    public function testEachKindHasItsShape(): void
    {
        $shapes = self::shapes();

        self::assertInstanceOf(YesNoShape::class, $shapes->of(self::yesNo()));
        self::assertInstanceOf(ChoiceShape::class, $shapes->of(self::choice()));
    }

    public function testAKindWithoutAShapeFailsWhenTheMapIsBuilt(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn (): QuestionShapes => new QuestionShapes([
                'yes_no' => new YesNoShape(new AnswerFactory(), new Probability()),
            ])
        );
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn (): QuestionShapes => new QuestionShapes([
                'yes_no' => new YesNoShape(new AnswerFactory(), new Probability()),
                'choice' => new \stdClass(),
            ])
        );
    }

    public function testAYesNoQuestionTakesOneNumber(): void
    {
        $shape = self::shapes()->of(self::yesNo());

        self::assertSame(1, $shape->properties(self::yesNo()));
        self::assertSame(['type' => 'number'], $shape->schema(self::yesNo()));
    }

    public function testAChoiceTakesItselfAndOneNumberPerOption(): void
    {
        $shape = self::shapes()->of(self::choice());

        self::assertSame(3, $shape->properties(self::choice()));
        self::assertSame(
            [
                'type' => 'object',
                'properties' => ['delivery' => ['type' => 'number'], 'quality' => ['type' => 'number']],
                'required' => ['delivery', 'quality'],
                'additionalProperties' => false,
            ],
            $shape->schema(self::choice())
        );
    }

    /**
     * @param mixed $value
     * @param float|null $expected
     */
    #[DataProvider('yesNoValues')]
    public function testAYesNoAnswerIsReadOnlyFromAProbability(mixed $value, ?float $expected): void
    {
        $answer = self::shapes()->of(self::yesNo())->read(self::yesNo(), $value);

        self::assertSame('is_complaint', $answer->getQuestionId());
        self::assertSame($expected !== null, $answer->isReadable());
        self::assertSame($expected, $answer->probabilityOf('yes'));
    }

    public function testAChoiceIsReadWhenEveryOfferedOptionHasAProbability(): void
    {
        $answer = self::shapes()->of(self::choice())->read(
            self::choice(),
            ['delivery' => 1, 'quality' => 0.25, 'not_offered' => 0.5]
        );

        self::assertTrue($answer->isReadable());
        self::assertSame(['delivery' => 1.0, 'quality' => 0.25], $answer->getProbabilities());
    }

    /**
     * @param mixed $value
     */
    #[DataProvider('unreadableChoices')]
    public function testAChoiceMissingAnOptionOrOutOfRangeIsUnreadable(mixed $value): void
    {
        $answer = self::shapes()->of(self::choice())->read(self::choice(), $value);

        self::assertFalse($answer->isReadable());
        self::assertSame('category', $answer->getQuestionId());
    }

    /**
     * @return array<string, array{0: mixed, 1: float|null}>
     */
    public static function yesNoValues(): array
    {
        return [
            'a fraction' => [0.4, 0.4],
            'zero' => [0, 0.0],
            'one' => [1, 1.0],
            'above one' => [1.01, null],
            'below zero' => [-0.1, null],
            'a numeric string' => ['0.5', null],
            'a boolean' => [true, null],
            'missing' => [null, null],
            'an object' => [['yes' => 0.5], null],
            'not a number' => [NAN, null],
        ];
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unreadableChoices(): array
    {
        return [
            'an option missing' => [['delivery' => 0.5]],
            'an option out of range' => [['delivery' => 0.5, 'quality' => 2]],
            'an option as text' => [['delivery' => 0.5, 'quality' => 'high']],
            'a number instead of an object' => [0.5],
            'missing' => [null],
        ];
    }

    private static function shapes(): QuestionShapes
    {
        return new QuestionShapes([
            'yes_no' => new YesNoShape(new AnswerFactory(), new Probability()),
            'choice' => new ChoiceShape(new AnswerFactory(), new Probability()),
        ]);
    }

    private static function yesNo(): QuestionInterface
    {
        return (new QuestionFactory())->yesNo('is_complaint', 'Is it a complaint?');
    }

    private static function choice(): QuestionInterface
    {
        return (new QuestionFactory())->choice('category', 'Which category?', [
            'delivery' => 'About shipping.',
            'quality' => 'About the product.',
        ]);
    }
}
