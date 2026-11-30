<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\WritingResult;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingResultFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WritingResultTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var WritingResultFactory
     */
    private WritingResultFactory $results;
    /**
     * @var UsageFactory
     */
    private UsageFactory $usages;

    protected function setUp(): void
    {
        $this->results = new WritingResultFactory();
        $this->usages = new UsageFactory();
    }

    public function testAnAnsweredResultKeepsWhatTheModelWrote(): void
    {
        $result = $this->results->answered(
            '{"summary":"Short."}',
            ['summary' => 'Short.'],
            $this->usages->create(10, 5),
            'example_provider',
            'sample-model-1'
        );

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('{"summary":"Short."}', $result->getText());
        self::assertSame(['summary' => 'Short.'], $result->getData());
        self::assertSame(5, $result->getUsage()->getOutputTokens());
        self::assertSame('example_provider', $result->getProvider());
        self::assertSame('sample-model-1', $result->getModel());
    }

    public function testFreeTextHasNoData(): void
    {
        $result = $this->results->answered('Free text.', null, $this->usages->create(1, 1), 'example_provider', '');

        self::assertNull($result->getData());
    }

    #[DataProvider('refusals')]
    public function testAnUnansweredResultHoldsNoTextNoDataAndNoUsage(Outcome $outcome): void
    {
        $result = $this->results->unanswered($outcome);

        self::assertSame($outcome, $result->getOutcome());
        self::assertSame('', $result->getText());
        self::assertNull($result->getData());
        self::assertSame(0, $result->getUsage()->getInputTokens() + $result->getUsage()->getOutputTokens());
        self::assertSame('', $result->getProvider());
    }

    public function testAnUnansweredResultCarriesTheTokensAnUnusableAnswerSpent(): void
    {
        $usage = $this->usages->create(120, 2000);

        $result = $this->results->unanswered(Outcome::Malformed, 'example_provider', 'sample-model-1', $usage);

        self::assertSame($usage, $result->getUsage());
        self::assertSame('', $result->getText());
    }

    public function testUnansweredCannotBeAnswered(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            fn () => $this->results->unanswered(Outcome::Answered, 'example_provider', 'sample-model-1')
        );
    }

    public function testAnAnsweredResultHoldsText(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            fn () => $this->results->answered('', ['a' => 1], $this->usages->create(1, 1), 'example_provider', '')
        );
    }

    public function testAnAnsweredResultNamesItsProvider(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROVIDER,
            fn () => $this->results->answered('Text.', null, $this->usages->create(1, 1), '', '')
        );
    }

    public function testAResultThatIsNotAnsweredRefusesText(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            fn () => new WritingResult(Outcome::Refused, $this->usages->create(0, 0), 'I cannot.')
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            fn () => new WritingResult(Outcome::Malformed, $this->usages->create(0, 0), '', ['a' => 1])
        );
    }

    #[DataProvider('invalidModels')]
    public function testAModelNameOutsideTheGrammarIsRefused(string $model): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_MODEL,
            fn () => $this->results->answered('Text.', null, $this->usages->create(1, 1), 'example_provider', $model)
        );
    }

    public function testAProviderCodeOutsideTheGrammarIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_PROVIDER,
            fn () => $this->results->unanswered(Outcome::Failed, 'example-provider')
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
            'a tag' => ['<script>'],
            '129 characters' => [str_repeat('m', 129)],
        ];
    }

    public function testAnUnansweredResultKeepsTheReasonItIsGiven(): void
    {
        $result = $this->results->unanswered(Outcome::Refused, 'example_provider', '', null, 'content_policy');

        self::assertSame('content_policy', $result->getReason());
        self::assertSame('', $this->results->unanswered(Outcome::TimedOut)->getReason());
    }

    #[DataProvider('invalidReasons')]
    public function testAReasonOutsideTheGrammarIsRefused(string $reason): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_CALL_REASON,
            fn () => $this->results->unanswered(Outcome::Failed, '', '', null, $reason)
        );
    }

    public function testAnAnsweredResultHasNoReason(): void
    {
        $answered = $this->results->answered('Text.', null, $this->usages->create(1, 1), 'example_provider', '');

        self::assertSame('', $answered->getReason());
        self::assertRequestRefused(
            InvalidRequestException::REASON_CALL_REASON,
            fn () => new WritingResult(
                Outcome::Answered,
                $this->usages->create(1, 1),
                'Text.',
                null,
                'example_provider',
                '',
                'unauthorized'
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
            'too long' => [str_repeat('a', 33)],
        ];
    }
}
