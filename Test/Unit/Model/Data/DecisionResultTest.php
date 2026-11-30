<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\AnswerInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\DecisionResult;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\AnswerFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionResultFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\QuestionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DecisionResultTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var AnswerFactory
     */
    private AnswerFactory $answers;
    /**
     * @var DecisionResultFactory
     */
    private DecisionResultFactory $results;
    /**
     * @var UsageFactory
     */
    private UsageFactory $usages;
    /**
     * @var ThresholdsInterface
     */
    private ThresholdsInterface $thresholds;
    /**
     * @var DecisionRequestInterface
     */
    private DecisionRequestInterface $request;

    protected function setUp(): void
    {
        $questions = new QuestionFactory();
        $this->answers = new AnswerFactory();
        $this->results = new DecisionResultFactory();
        $this->usages = new UsageFactory();
        $this->thresholds = (new ThresholdsFactory())->create(0.85, 0.15);
        $this->request = (new DecisionRequestFactory())->create('A sample text.', [
            $questions->yesNo('is_sample', 'Is it a sample?'),
            $questions->choice('kind', 'Which kind?', ['first' => 'The first.', 'second' => 'The second.']),
        ]);
    }

    public function testAnAnsweredResultHoldsOneAnswerPerQuestionInTheRequestsOrder(): void
    {
        $kind = $this->answers->choice('kind', ['first' => 0.9, 'second' => 0.1]);
        $isSample = $this->answers->yesNo('is_sample', 0.95);

        $result = $this->answered(['kind' => $kind, 'is_sample' => $isSample]);

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame(['is_sample' => $isSample, 'kind' => $kind], $result->getAnswers());
        self::assertNull($result->answer('not_asked'));
        self::assertSame($kind, $result->answer('kind'));
        $answer = $result->answer('is_sample');
        self::assertSame($isSample, $answer);
        self::assertSame(Verdict::Yes, $answer->verdict($result->getThresholds()));
        self::assertSame('first', $kind->chosen($result->getThresholds()));
        self::assertSame('example_provider', $result->getProvider());
        self::assertSame('sample-model-1', $result->getModel());
        self::assertSame(42, $result->getUsage()->getInputTokens());
        self::assertFalse($result->isEstimated());
    }

    public function testAnUnreadableAnswerStandsBesideReadableOnes(): void
    {
        $result = $this->answered([
            'is_sample' => $this->answers->unreadable('is_sample'),
            'kind' => $this->answers->choice('kind', ['second' => 0.9]),
        ]);

        self::assertSame(Verdict::Uncertain, $result->answer('is_sample')?->verdict($this->thresholds));
        self::assertSame('second', $result->answer('kind')?->chosen($this->thresholds));
    }

    public function testAnEstimatedResultSaysSo(): void
    {
        $result = $this->results->answered(
            $this->request,
            $this->allAnswered(),
            $this->thresholds,
            $this->usages->create(1, 1),
            'example_provider',
            '',
            true
        );

        self::assertTrue($result->isEstimated());
    }

    public function testAnAnswerMissingForAQuestionIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_ANSWERS,
            fn () => $this->answered(['is_sample' => $this->answers->yesNo('is_sample', 0.5)])
        );
    }

    public function testAnAnswerToAQuestionThatWasNotAskedIsRefused(): void
    {
        $answers = $this->allAnswered() + ['extra' => $this->answers->yesNo('extra', 0.5)];

        self::assertRequestRefused(InvalidRequestException::REASON_ANSWERS, fn () => $this->answered($answers));
    }

    public function testAnAnswerFiledUnderAnotherQuestionsIdIsRefused(): void
    {
        $answers = [
            'is_sample' => $this->answers->unreadable('kind'),
            'kind' => $this->answers->unreadable('is_sample'),
        ];

        self::assertRequestRefused(InvalidRequestException::REASON_ANSWERS, fn () => $this->answered($answers));
    }

    public function testAnAnswerToAYesNoQuestionWithAnotherKeyIsRefused(): void
    {
        $answers = [
            'is_sample' => $this->answers->choice('is_sample', ['no' => 0.9]),
            'kind' => $this->answers->unreadable('kind'),
        ];

        self::assertRequestRefused(InvalidRequestException::REASON_OPTION, fn () => $this->answered($answers));
    }

    public function testAnAnswerNamingAnOptionTheChoiceDidNotOfferIsRefused(): void
    {
        $answers = [
            'is_sample' => $this->answers->unreadable('is_sample'),
            'kind' => $this->answers->choice('kind', ['first' => 0.5, 'third' => 0.5]),
        ];

        self::assertRequestRefused(InvalidRequestException::REASON_OPTION, fn () => $this->answered($answers));
    }

    public function testAnAnsweredResultNamesItsProvider(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROVIDER,
            fn () => $this->results->answered(
                $this->request,
                $this->allAnswered(),
                $this->thresholds,
                $this->usages->create(1, 1),
                '',
                'sample-model-1',
                false
            )
        );
    }

    public function testAnAnsweredResultIsBuiltWithItsRequest(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            fn () => new DecisionResult(
                Outcome::Answered,
                $this->thresholds,
                $this->usages->create(1, 1),
                $this->allAnswered(),
                'example_provider'
            )
        );
    }

    #[DataProvider('refusals')]
    public function testAnUnansweredResultHoldsNoAnswer(Outcome $outcome): void
    {
        $result = $this->results->unanswered($outcome, $this->thresholds);

        self::assertSame($outcome, $result->getOutcome());
        self::assertSame([], $result->getAnswers());
        self::assertNull($result->answer('is_sample'));
        self::assertSame('', $result->getProvider());
        self::assertSame('', $result->getModel());
        self::assertSame(0, $result->getUsage()->getInputTokens() + $result->getUsage()->getOutputTokens());
        self::assertSame($this->thresholds, $result->getThresholds());
    }

    public function testAnUnansweredResultMayNameWhatWasAsked(): void
    {
        $result = $this->results->unanswered(Outcome::TimedOut, $this->thresholds, 'example_provider', 'model-a');

        self::assertSame('example_provider', $result->getProvider());
        self::assertSame('model-a', $result->getModel());
    }

    public function testAnUnansweredResultCarriesTheTokensAnUnusableAnswerSpent(): void
    {
        $usage = $this->usages->create(300, 40);

        $result = $this->results->unanswered(
            Outcome::Malformed,
            $this->thresholds,
            'example_provider',
            'model-a',
            $usage
        );

        self::assertSame($usage, $result->getUsage());
        self::assertSame([], $result->getAnswers());
    }

    public function testUnansweredCannotBeAnswered(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            fn () => $this->results->unanswered(Outcome::Answered, $this->thresholds, 'example_provider')
        );
    }

    public function testAResultThatIsNotAnsweredRefusesAnswers(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_ANSWERS,
            fn () => new DecisionResult(
                Outcome::Failed,
                $this->thresholds,
                $this->usages->create(0, 0),
                $this->allAnswered()
            )
        );
    }

    #[DataProvider('invalidModels')]
    public function testAModelNameOutsideTheGrammarIsRefused(string $model): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_MODEL,
            fn () => $this->results->unanswered(Outcome::Failed, $this->thresholds, 'example_provider', $model)
        );
    }

    #[DataProvider('validModels')]
    public function testAModelNameInTheGrammarIsAccepted(string $model): void
    {
        $result = $this->results->unanswered(Outcome::Failed, $this->thresholds, 'example_provider', $model);

        self::assertSame($model, $result->getModel());
    }

    public function testAProviderCodeOutsideTheGrammarIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROVIDER,
            fn () => $this->results->unanswered(Outcome::Failed, $this->thresholds, 'Example Provider')
        );
    }

    /**
     * @return array<string, array{0: Outcome}>
     */
    public static function refusals(): array
    {
        $refusals = [];
        foreach (Outcome::cases() as $outcome) {
            if (!$outcome->isAnswered()) {
                $refusals[$outcome->value] = [$outcome];
            }
        }

        return $refusals;
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidModels(): array
    {
        return [
            'a space' => ['sample model'],
            'a tag' => ['<b>model</b>'],
            '129 characters' => [str_repeat('m', 129)],
            'a trailing newline' => ["model\n"],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validModels(): array
    {
        return [
            '128 characters' => [str_repeat('m', 128)],
            'every allowed sign' => ['Org/Model-1.5_mini:latest'],
        ];
    }

    /**
     * @param array<string, AnswerInterface> $answers
     * @return DecisionResultInterface
     */
    private function answered(array $answers): DecisionResultInterface
    {
        return $this->results->answered(
            $this->request,
            $answers,
            $this->thresholds,
            $this->usages->create(42, 7),
            'example_provider',
            'sample-model-1',
            false
        );
    }

    /**
     * @return array<string, AnswerInterface>
     */
    private function allAnswered(): array
    {
        return [
            'is_sample' => $this->answers->yesNo('is_sample', 0.5),
            'kind' => $this->answers->choice('kind', ['first' => 0.5]),
        ];
    }

    public function testAnUnansweredResultKeepsTheReasonItIsGiven(): void
    {
        $result = $this->results->unanswered(
            Outcome::Failed,
            $this->thresholds,
            'example_provider',
            'sample-model-1',
            null,
            'unauthorized'
        );

        self::assertSame('unauthorized', $result->getReason());
        self::assertSame('', $this->results->unanswered(Outcome::TimedOut, $this->thresholds)->getReason());
    }

    #[DataProvider('invalidReasons')]
    public function testAReasonOutsideTheGrammarIsRefused(string $reason): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_CALL_REASON,
            fn () => $this->results->unanswered(Outcome::Failed, $this->thresholds, '', '', null, $reason)
        );
    }

    public function testAnAnsweredResultHasNoReason(): void
    {
        $answered = $this->results->answered(
            $this->request,
            $this->allAnswered(),
            $this->thresholds,
            $this->usages->create(1, 1),
            'example_provider',
            '',
            false
        );

        self::assertSame('', $answered->getReason());
        self::assertRequestRefused(
            InvalidRequestException::REASON_CALL_REASON,
            fn () => new DecisionResult(
                Outcome::Answered,
                $this->thresholds,
                $this->usages->create(1, 1),
                $this->allAnswered(),
                'example_provider',
                '',
                false,
                'unauthorized',
                $this->request
            )
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidReasons(): array
    {
        return [
            'a sentence' => ['Your key is wrong.'],
            'upper case' => ['Unauthorized'],
            'a leading digit' => ['401_unauthorized'],
            'too long' => [str_repeat('a', 33)],
            'a dash' => ['rate-limited'],
        ];
    }
}
