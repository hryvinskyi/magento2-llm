<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Journal;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A call record is valid by construction, and cuts an over-long text at a character boundary
 */
class CallRecordTest extends TestCase
{
    use AssertsRefusal;

    public function testItKeepsWhatItIsGiven(): void
    {
        $record = (new CallRecordFactory())->create(
            'test_feature',
            Ability::Decision,
            Outcome::Answered,
            (new UsageFactory())->create(120, 30, 2),
            845,
            'test_provider',
            'test-model-1',
            '',
            true,
            'What was asked.',
            'What was answered.'
        );

        self::assertSame('test_feature', $record->getFeatureKey());
        self::assertSame(Ability::Decision, $record->getAbility());
        self::assertSame(Outcome::Answered, $record->getOutcome());
        self::assertSame(2, $record->getUsage()->getRequests());
        self::assertSame(845, $record->getDurationMs());
        self::assertSame('test_provider', $record->getProviderCode());
        self::assertSame('test-model-1', $record->getModel());
        self::assertSame('', $record->getReason());
        self::assertTrue($record->isEstimated());
        self::assertSame('What was asked.', $record->getRequestText());
        self::assertSame('What was answered.', $record->getAnswerText());
        self::assertNull($record->getCostNano());
        self::assertFalse($record->isCostEstimated());
        self::assertNull($record->getCostSource());
    }

    public function testItKeepsTheCostAndWhereItsPriceCameFrom(): void
    {
        $record = $this->costing(31250000, false, PriceSource::Manual);

        self::assertSame(31250000, $record->getCostNano());
        self::assertFalse($record->isCostEstimated());
        self::assertSame(PriceSource::Manual, $record->getCostSource());
    }

    public function testATimedOutCallKeepsAnEstimatedCostOfZeroOrMore(): void
    {
        $record = $this->costing(0, true, PriceSource::Catalogue);

        self::assertSame(0, $record->getCostNano());
        self::assertTrue($record->isCostEstimated());
    }

    /**
     * @param int|null $costNano
     * @param bool $estimated
     * @param PriceSource|null $source
     */
    #[DataProvider('costRefusals')]
    public function testEveryRuleOfTheCostIsKept(?int $costNano, bool $estimated, ?PriceSource $source): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_COST,
            fn () => $this->costing($costNano, $estimated, $source)
        );
    }

    /**
     * @return array<string, array{0: int|null, 1: bool, 2: PriceSource|null}>
     */
    public static function costRefusals(): array
    {
        return [
            'a cost without its source' => [100, false, null],
            'a source without its cost' => [null, false, PriceSource::Catalogue],
            'a negative cost' => [-1, false, PriceSource::Catalogue],
            'an estimate of no cost' => [null, true, null],
        ];
    }

    public function testAFailedCallMayNameNoProviderAndKeepsItsReason(): void
    {
        $record = (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::Failed,
            (new UsageFactory())->create(0, 0, 0),
            3,
            '',
            '',
            'refused_address'
        );

        self::assertSame('', $record->getProviderCode());
        self::assertSame('refused_address', $record->getReason());
        self::assertNull($record->getRequestText());
        self::assertNull($record->getAnswerText());
    }

    /**
     * @param string $reason
     * @param callable(CallRecordFactory, UsageInterface): mixed $build
     */
    #[DataProvider('refusals')]
    public function testEveryRuleIsKept(string $reason, callable $build): void
    {
        self::assertRequestRefused(
            $reason,
            static fn () => $build(new CallRecordFactory(), (new UsageFactory())->create(1, 1))
        );
    }

    /**
     * @return array<string, array{0: string, 1: callable(CallRecordFactory, UsageInterface): mixed}>
     */
    public static function refusals(): array
    {
        $call = static fn (
            string $feature = 'test_feature',
            Outcome $outcome = Outcome::Failed,
            string $provider = 'test_provider',
            string $model = 'test-model',
            string $reason = '',
            int $durationMs = 10
        ): callable => static fn (CallRecordFactory $records, UsageInterface $usage) => $records->create(
            $feature,
            Ability::Writing,
            $outcome,
            $usage,
            $durationMs,
            $provider,
            $model,
            $reason
        );
        $usage = static fn (int $in, int $out, int $requests): callable =>
            static fn (CallRecordFactory $records) => $records->create(
                'test_feature',
                Ability::Writing,
                Outcome::Failed,
                (new UsageFactory())->create($in, $out, $requests),
                10
            );

        return [
            'an empty feature key' => [InvalidRequestException::REASON_FEATURE_KEY, $call('')],
            'a feature key outside the grammar' => [InvalidRequestException::REASON_FEATURE_KEY, $call('Test-Feature')],
            'a feature key too long' => [InvalidRequestException::REASON_FEATURE_KEY, $call(str_repeat('a', 65))],
            'a call that was off' => [InvalidRequestException::REASON_OUTCOME, $call('test_feature', Outcome::Off)],
            'a call that was not configured' => [
                InvalidRequestException::REASON_OUTCOME,
                $call('test_feature', Outcome::NotConfigured),
            ],
            'a call that was over budget' => [
                InvalidRequestException::REASON_OUTCOME,
                $call('test_feature', Outcome::OverBudget),
            ],
            'a provider code outside the grammar' => [
                InvalidRequestException::REASON_PROVIDER,
                $call('test_feature', Outcome::Failed, 'Test Provider'),
            ],
            'an answered call without a provider' => [
                InvalidRequestException::REASON_PROVIDER,
                $call('test_feature', Outcome::Answered, ''),
            ],
            'a model outside the grammar' => [
                InvalidRequestException::REASON_MODEL,
                $call('test_feature', Outcome::Failed, 'test_provider', 'a model'),
            ],
            'a reason that is a sentence' => [
                InvalidRequestException::REASON_CALL_REASON,
                $call('test_feature', Outcome::Failed, 'test_provider', 'test-model', 'The host said no.'),
            ],
            'a reason too long' => [
                InvalidRequestException::REASON_CALL_REASON,
                $call('test_feature', Outcome::Failed, 'test_provider', 'test-model', str_repeat('a', 33)),
            ],
            'a reason on an answered call' => [
                InvalidRequestException::REASON_CALL_REASON,
                $call('test_feature', Outcome::Answered, 'test_provider', 'test-model', 'timeout'),
            ],
            'a negative duration' => [
                InvalidRequestException::REASON_DURATION,
                $call('test_feature', Outcome::Failed, 'test_provider', 'test-model', '', -1),
            ],
            'a duration the journal cannot hold' => [
                InvalidRequestException::REASON_DURATION,
                $call('test_feature', Outcome::Failed, 'test_provider', 'test-model', '', PHP_INT_MAX),
            ],
            'more requests than the journal holds' => [
                InvalidRequestException::REASON_USAGE,
                $usage(0, 0, CallRecordInterface::MAX_REQUESTS + 1),
            ],
            'more input tokens than the journal holds' => [
                InvalidRequestException::REASON_USAGE,
                $usage(CallRecordInterface::MAX_COUNT + 1, 0, 1),
            ],
            'more output tokens than the journal holds' => [
                InvalidRequestException::REASON_USAGE,
                $usage(0, CallRecordInterface::MAX_COUNT + 1, 1),
            ],
        ];
    }

    public function testAReasonOfThirtyTwoCharactersIsKept(): void
    {
        $reason = 'a' . str_repeat('b', 31);

        self::assertSame($reason, $this->failedWith($reason)->getReason());
    }

    public function testATextOfTheMaximumLengthIsKeptWhole(): void
    {
        $text = str_repeat('a', CallRecordInterface::MAX_TEXT_BYTES);

        self::assertSame($text, $this->answeredWith($text)->getRequestText());
    }

    public function testALongerTextIsCutAndTheCutIsMarked(): void
    {
        $text = str_repeat('a', CallRecordInterface::MAX_TEXT_BYTES + 1);

        $kept = (string) $this->answeredWith($text, $text)->getAnswerText();

        self::assertSame(CallRecordInterface::MAX_TEXT_BYTES, strlen($kept));
        self::assertStringEndsWith('a' . CallRecordInterface::TEXT_CUT_MARK, $kept);
    }

    public function testACharacterOnTheEdgeIsNeverSplit(): void
    {
        $room = CallRecordInterface::MAX_TEXT_BYTES - strlen(CallRecordInterface::TEXT_CUT_MARK);
        // A four-byte character that starts two bytes before the room ends: it would be split in half.
        $text = str_repeat('a', $room - 2) . "\u{1F600}" . str_repeat('b', 10);

        $kept = (string) $this->answeredWith($text)->getRequestText();

        self::assertTrue(mb_check_encoding($kept, 'UTF-8'), 'The cut split a character.');
        self::assertSame(str_repeat('a', $room - 2) . CallRecordInterface::TEXT_CUT_MARK, $kept);
        self::assertLessThanOrEqual(CallRecordInterface::MAX_TEXT_BYTES, strlen($kept));
    }

    public function testACharacterThatEndsExactlyAtTheEdgeIsKept(): void
    {
        $room = CallRecordInterface::MAX_TEXT_BYTES - strlen(CallRecordInterface::TEXT_CUT_MARK);
        $text = str_repeat('a', $room - 2) . 'é' . str_repeat('b', 10);

        $kept = (string) $this->answeredWith($text)->getRequestText();

        self::assertSame(str_repeat('a', $room - 2) . 'é' . CallRecordInterface::TEXT_CUT_MARK, $kept);
    }

    public function testWhoAskedAndTheSubjectAreKept(): void
    {
        $record = $this->askedBy('admin', 12, 'Banner message · en → de');

        self::assertSame('admin', $record->getActor());
        self::assertSame(12, $record->getActorUserId());
        self::assertSame('Banner message · en → de', $record->getSubject());
    }

    public function testWithoutThemNobodyAskedAboutNothing(): void
    {
        $record = $this->answeredWith('asked');

        self::assertSame('', $record->getActor());
        self::assertNull($record->getActorUserId());
        self::assertSame('', $record->getSubject());
    }

    /**
     * @param string $actor
     * @param int|null $userId
     * @param string $subject
     * @param string $reason
     */
    #[DataProvider('askerRefusals')]
    public function testEveryRuleOfWhoAskedAndTheSubjectIsKept(
        string $actor,
        ?int $userId,
        string $subject,
        string $reason
    ): void {
        self::assertRequestRefused($reason, fn () => $this->askedBy($actor, $userId, $subject));
    }

    /**
     * @return array<string, array{0: string, 1: int|null, 2: string, 3: string}>
     */
    public static function askerRefusals(): array
    {
        return [
            'an actor outside the grammar' => ['Admin', null, '', InvalidRequestException::REASON_ACTOR],
            'an actor that is too long' => [str_repeat('a', 17), null, '', InvalidRequestException::REASON_ACTOR],
            'a user id of nobody named' => ['', 3, '', InvalidRequestException::REASON_ACTOR],
            'a user id of 0' => ['admin', 0, '', InvalidRequestException::REASON_ACTOR],
            'a subject with a line break' => ['', null, "one\ntwo", InvalidRequestException::REASON_SUBJECT],
            'a subject with a NUL' => ['', null, "one\0two", InvalidRequestException::REASON_SUBJECT],
            'a subject that is not UTF-8' => ['', null, "caf\xE9", InvalidRequestException::REASON_SUBJECT],
        ];
    }

    public function testALongerSubjectIsCutAtACharacterAndTheCutIsMarked(): void
    {
        $subject = $this->askedBy('', null, str_repeat('é', 300))->getSubject();

        self::assertSame(CallRecordInterface::MAX_SUBJECT_CHARS, mb_strlen($subject, 'UTF-8'));
        self::assertSame(
            str_repeat('é', CallRecordInterface::MAX_SUBJECT_CHARS - 1) . CallRecordInterface::TEXT_CUT_MARK,
            $subject
        );
    }

    private function askedBy(string $actor, ?int $userId, string $subject): CallRecordInterface
    {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::Answered,
            (new UsageFactory())->create(1, 1),
            10,
            'test_provider',
            'test-model',
            '',
            false,
            null,
            null,
            null,
            false,
            null,
            $actor,
            $userId,
            $subject
        );
    }

    private function answeredWith(string $requestText, ?string $answerText = null): CallRecordInterface
    {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::Answered,
            (new UsageFactory())->create(1, 1),
            10,
            'test_provider',
            'test-model',
            '',
            false,
            $requestText,
            $answerText
        );
    }

    private function costing(?int $costNano, bool $estimated, ?PriceSource $source): CallRecordInterface
    {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::TimedOut,
            (new UsageFactory())->create(0, 0),
            20000,
            'test_provider',
            'test-model',
            'timeout',
            false,
            null,
            null,
            $costNano,
            $estimated,
            $source
        );
    }

    private function failedWith(string $reason): CallRecordInterface
    {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::TimedOut,
            (new UsageFactory())->create(1, 0),
            30000,
            'test_provider',
            'test-model',
            $reason
        );
    }
}
