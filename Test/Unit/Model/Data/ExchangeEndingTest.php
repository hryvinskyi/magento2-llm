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
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ExchangeEndingFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An ending holds an outcome a protocol may end a call with and a reason code, nothing else
 */
class ExchangeEndingTest extends TestCase
{
    use AssertsRefusal;

    #[DataProvider('endingOutcomes')]
    public function testItKeepsAnOutcomeAProtocolMayEndACallWithAndItsReason(Outcome $outcome): void
    {
        $ending = (new ExchangeEndingFactory())->create($outcome, 'cut_off');

        self::assertSame($outcome, $ending->getOutcome());
        self::assertSame('cut_off', $ending->getReason());
    }

    /**
     * @return array<string, array{0: Outcome}>
     */
    public static function endingOutcomes(): array
    {
        return [
            'timed out' => [Outcome::TimedOut],
            'failed' => [Outcome::Failed],
            'malformed' => [Outcome::Malformed],
            'refused' => [Outcome::Refused],
        ];
    }

    #[DataProvider('outcomesNoExchangeEndsWith')]
    public function testAnOutcomeNoExchangeEndsWithIsRefused(Outcome $outcome): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            static fn () => (new ExchangeEndingFactory())->create($outcome, 'rejected')
        );
    }

    /**
     * @return array<string, array{0: Outcome}>
     */
    public static function outcomesNoExchangeEndsWith(): array
    {
        return [
            'answered' => [Outcome::Answered],
            'off' => [Outcome::Off],
            'not configured' => [Outcome::NotConfigured],
            'over budget' => [Outcome::OverBudget],
        ];
    }

    #[DataProvider('reasonsThatAreNotCodes')]
    public function testAReasonThatIsNotACodeIsRefused(string $reason): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_CALL_REASON,
            static fn () => (new ExchangeEndingFactory())->create(Outcome::Failed, $reason)
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function reasonsThatAreNotCodes(): array
    {
        return [
            'empty' => [''],
            'a sentence' => ['The key is revoked'],
            'upper case' => ['Unauthorized'],
            'a leading digit' => ['401_unauthorized'],
            'too long' => [str_repeat('a', 33)],
            'a trailing line break' => ["rejected\n"],
        ];
    }
}
