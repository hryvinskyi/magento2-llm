<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Call\CallActorInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\ActorWording;
use Hryvinskyi\Llm\Model\Usage\Answer\FailureExplanation;
use Hryvinskyi\Llm\Model\Usage\Answer\ReasonWording;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every reason code the core publishes — its own, the ones protocol adapters share, every transport failure — has a
 * phrase of its own; a code nobody words reads "Failed" unless a module contributed a phrase for it; no phrase and no
 * explanation carries a status number; an answered request is explained by nothing; each actor has its phrase
 */
class WordingTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function publishedReasons(): array
    {
        $codes = array_merge(
            array_values((new \ReflectionClass(CoreReasonInterface::class))->getConstants()),
            array_values((new \ReflectionClass(ProtocolReasonInterface::class))->getConstants()),
            array_map(static fn (TransportFailure $failure): string => $failure->value, TransportFailure::cases())
        );
        $cases = [];
        foreach ($codes as $code) {
            self::assertIsString($code);
            $cases[$code] = [$code];
        }

        return $cases;
    }

    #[DataProvider('publishedReasons')]
    public function testEveryPublishedReasonHasAPhraseOfItsOwn(string $reason): void
    {
        $phrase = (new ReasonWording())->phraseFor($reason);

        self::assertNotSame('Failed', $phrase, $reason);
        self::assertNotSame('', trim($phrase), $reason);
    }

    #[DataProvider('publishedReasons')]
    public function testNoPhraseOrExplanationCarriesAStatusNumber(string $reason): void
    {
        self::assertDoesNotMatchRegularExpression('/\b[1-5][0-9]{2}\b/', (new ReasonWording())->phraseFor($reason));
        foreach (Outcome::cases() as $outcome) {
            self::assertDoesNotMatchRegularExpression(
                '/\b[1-5][0-9]{2}\b/',
                (string) (new FailureExplanation())->explain($outcome, $reason)
            );
        }
    }

    public function testTheWordsTheDesignNamesAreTheReasonsPhrases(): void
    {
        $wording = new ReasonWording();

        self::assertSame('Asked to slow down', $wording->phraseFor(ProtocolReasonInterface::RATE_LIMITED));
        self::assertSame('No answer', $wording->phraseFor(TransportFailure::Timeout->value));
        self::assertSame('Key refused', $wording->phraseFor(ProtocolReasonInterface::UNAUTHORIZED));
        self::assertSame('Key refused', $wording->phraseFor(CoreReasonInterface::CREDENTIAL_REFUSED));
    }

    public function testACodeNobodyWordsIsFailedAndAContributedOneReadsAsContributed(): void
    {
        $wording = new ReasonWording(['context_exceeded' => 'Too long for the model']);

        self::assertSame('Failed', $wording->phraseFor('blocked_by_something'));
        self::assertSame('Failed', $wording->phraseFor(''));
        self::assertSame('Too long for the model', $wording->phraseFor('context_exceeded'));
        self::assertSame('Asked to slow down', $wording->phraseFor(ProtocolReasonInterface::RATE_LIMITED));
    }

    public function testAnAnsweredRequestIsExplainedByNothingAndEveryOtherOutcomeBySomething(): void
    {
        $explanations = new FailureExplanation();

        self::assertNull($explanations->explain(Outcome::Answered, ''));
        foreach (Outcome::cases() as $outcome) {
            if ($outcome->isAnswered()) {
                continue;
            }
            self::assertNotSame('', (string) $explanations->explain($outcome, 'a_code_nobody_explains'));
        }
        self::assertSame(
            'The provider refused the API key. Nothing was billed.',
            $explanations->explain(Outcome::Failed, ProtocolReasonInterface::UNAUTHORIZED)
        );
        self::assertStringStartsWith(
            'No answer came back within the time limit set in Setup.',
            (string) $explanations->explain(Outcome::TimedOut, TransportFailure::Timeout->value)
        );
        self::assertSame(
            'The request could not be completed.',
            $explanations->explain(Outcome::Failed, 'a_code_nobody_explains')
        );
    }

    public function testEachActorHasItsPhraseAndAnUnknownOneSaysSo(): void
    {
        $actors = new ActorWording();

        self::assertSame('asked by an admin', $actors->phraseFor(CallActorInterface::ADMIN));
        self::assertSame('the background run', $actors->phraseFor(CallActorInterface::CRON));
        self::assertSame('a console command', $actors->phraseFor(CallActorInterface::CLI));
        self::assertSame('asked from somewhere not known', $actors->phraseFor(CallActorInterface::UNKNOWN));
    }
}
