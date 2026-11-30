<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Model\Data\Answer\ChoiceAnswer;
use Hryvinskyi\Llm\Model\Data\Answer\YesNoAnswer;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Call\CallContext;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Data\WritingResult;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionResultFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\LooseDecisionResult;
use Hryvinskyi\Llm\Test\Unit\Fake\OversizedChoice;
use Hryvinskyi\Llm\Test\Unit\Fake\QuestionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The decision maker against fakes of every port: what it sends, what it returns, what it counts and whom it
 * tells, for every way a call can end
 */
class DecisionMakerTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var MakerFixture
     */
    private MakerFixture $fixture;

    protected function setUp(): void
    {
        $this->fixture = new MakerFixture('decision');
    }

    public function testAnAnsweredDecisionIsCheckedCountedToldAndReturned(): void
    {
        $request = self::request();
        $this->fixture->decisionProtocol->script = [$this->answeredBy(new Usage(120, 30, 1))];

        $result = $this->fixture->decisionMaker()->decide('test_feature', $request);

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertFalse($result->isEstimated());
        self::assertSame('test_provider', $result->getProvider());
        self::assertSame('test-model', $result->getModel());
        self::assertSame($this->fixture->thresholds, $result->getThresholds());
        self::assertSame(0.9, $result->answer('is_complaint')?->probabilityOf('yes'));
        self::assertSame([['test_feature', MakerFixture::DAILY_LIMIT]], $this->fixture->budget->reserved);
        self::assertSame([], $this->fixture->budget->added);
        self::assertSame([$request], $this->fixture->decisionProtocol->requests);
        self::assertSame([$this->fixture->connection], $this->fixture->decisionProtocol->connections);
        self::assertSame(0, $this->fixture->generatedDecisions->built);
        self::assertSame([], $this->fixture->writingProtocol->requests);

        $record = $this->onlyRecord();
        self::assertSame('test_feature', $record->getFeatureKey());
        self::assertSame(Ability::Decision, $record->getAbility());
        self::assertSame('test_provider', $record->getProviderCode());
        self::assertSame('test-model', $record->getModel());
        self::assertSame(Outcome::Answered, $record->getOutcome());
        self::assertSame('', $record->getReason());
        self::assertFalse($record->isEstimated());
        self::assertSame(120, $record->getUsage()->getInputTokens());
        self::assertSame(30, $record->getUsage()->getOutputTokens());
        self::assertSame(1, $record->getUsage()->getRequests());
        self::assertSame(250, $record->getDurationMs(), 'The duration is the difference of two clock readings.');
        self::assertSame(
            '{"state":"The parcel arrived two weeks late.","questions":['
            . '{"id":"is_complaint","kind":"yes_no","instructions":"Is it a complaint?"},'
            . '{"id":"category","kind":"choice","instructions":"Which category?",'
            . '"criteria":{"delivery":"About shipping.","quality":"About the product."}}]}',
            $record->getRequestText()
        );
        self::assertSame(
            '{"is_complaint":{"yes":0.9},"category":{"delivery":0.7,"quality":0.1}}',
            $record->getAnswerText()
        );
    }

    public function testTheRecordSaysWhoAskedAndWhatTheDecisionWasAbout(): void
    {
        $this->fixture->actor->code = 'cron';
        $this->fixture->decisionProtocol->script = [$this->answeredBy(new Usage(120, 30, 1))];

        $this->fixture->decisionMaker()->decide(
            'test_feature',
            self::request(),
            new CallContext('Review #1042')
        );

        $record = $this->onlyRecord();
        self::assertSame('cron', $record->getActor());
        self::assertNull($record->getActorUserId());
        self::assertSame('Review #1042', $record->getSubject());
    }

    public function testAFeatureThatIsOffSendsNothingAndTellsNobody(): void
    {
        $this->fixture->setSettings(false, true);

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Off, $result->getOutcome());
        self::assertSame('feature_off', $result->getReason());
        self::assertSame('', $result->getProvider());
        $this->assertNothingHappened();
    }

    public function testWhileTheModuleIsOffACallSaysSoAndSendsNothing(): void
    {
        $this->fixture->setSettings(false, false);
        $this->fixture->settings->stop = FeatureState::ModuleOff;

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Off, $result->getOutcome());
        self::assertSame('module_off', $result->getReason());
        $this->assertNothingHappened();
    }

    public function testAProviderThatRefusedTheKeyIsNotConfiguredSendsNothingAndTellsNobody(): void
    {
        $this->fixture->setSettings(true, false);
        $this->fixture->settings->stop = FeatureState::KeyRefused;

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        self::assertSame('credential_refused', $result->getReason());
        self::assertSame('', $result->getProvider());
        $this->assertNothingHappened();
    }

    public function testAFeatureWithoutAConnectionIsNotConfigured(): void
    {
        $this->fixture->setSettings(true, false);

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        self::assertSame('', $result->getReason());
        $this->assertNothingHappened();
    }

    public function testAProviderWhoseProtocolHasNoAdapterIsNotConfigured(): void
    {
        $result = $this->fixture->decisionMaker(false, false)->decide('test_feature', self::request());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        $this->assertNothingHappened();
    }

    public function testAFeatureOverItsLimitReservedOnceAndSentNothing(): void
    {
        $this->fixture->budget->allows = false;

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::OverBudget, $result->getOutcome());
        self::assertSame(CoreReasonInterface::DAILY_LIMIT, $result->getReason());
        self::assertSame([['test_feature', MakerFixture::DAILY_LIMIT]], $this->fixture->budget->reserved);
        self::assertSame([], $this->fixture->budget->added);
        self::assertSame([], $this->fixture->decisionProtocol->requests);
        self::assertSame([], $this->fixture->listener->records);
    }

    /**
     * @param string $area
     */
    #[DataProvider('forbiddenAreas')]
    public function testACallInAStorefrontOrWebApiAreaThrowsBeforeTheFeatureIsLookedUp(string $area): void
    {
        $this->fixture->area->forbiddenArea = $area;
        $maker = $this->fixture->decisionMaker();

        try {
            $maker->decide('not_registered', self::request());
            self::fail('A call in a forbidden area must throw.');
        } catch (ForbiddenAreaException $exception) {
            self::assertSame($area, $exception->getArea());
            self::assertSame(ForbiddenAreaException::REASON, $exception->getReason());
        }
        self::assertSame(0, $this->fixture->settings->reads);
        $this->assertNothingHappened();
    }

    public function testAnUnknownFeatureThrows(): void
    {
        $this->expectException(UnknownFeatureException::class);

        try {
            $this->fixture->decisionMaker()->decide('not_registered', self::request());
        } finally {
            self::assertSame(1, $this->fixture->area->checks);
            self::assertSame(0, $this->fixture->settings->reads);
        }
    }

    public function testAWritingFeatureCannotBeAskedToDecide(): void
    {
        $fixture = new MakerFixture('writing');

        self::assertRequestRefused(
            InvalidRequestException::REASON_ABILITY,
            static fn (): DecisionResultInterface => $fixture->decisionMaker()->decide('test_feature', self::request())
        );
        self::assertSame(0, $fixture->settings->reads);
    }

    public function testWhateverTheAdapterThrowsBecomesFailedAndIsLoggedWithoutTheCredential(): void
    {
        $this->fixture->decisionProtocol->script = [
            new \RuntimeException('The service refused key ' . MakerFixture::CREDENTIAL . ' at the gate.'),
        ];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('test_provider', $result->getProvider());
        self::assertSame([], $result->getAnswers());
        $record = $this->onlyRecord();
        self::assertSame(Outcome::Failed, $record->getOutcome());
        self::assertSame(CoreReasonInterface::EXCEPTION, $record->getReason());
        self::assertNull($record->getAnswerText());
        self::assertStringContainsString('at the gate', $this->fixture->log());
        self::assertStringContainsString('[redacted]', $this->fixture->log());
        self::assertStringNotContainsString(MakerFixture::CREDENTIAL, $this->fixture->log());
    }

    public function testAnErrorTheAdapterThrowsIsCaughtToo(): void
    {
        $this->fixture->decisionProtocol->script = [new \TypeError('An adapter bug.')];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::EXCEPTION, $this->onlyRecord()->getReason());
    }

    public function testAnAnsweredDecisionMissingAnAnswerIsMalformedAndKeepsItsUsage(): void
    {
        $this->fixture->decisionProtocol->script = [new LooseDecisionResult(
            Outcome::Answered,
            $this->fixture->thresholds,
            new Usage(80, 12, 1),
            ['is_complaint' => new YesNoAnswer('is_complaint', 0.9)]
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame([], $result->getAnswers());
        self::assertSame(80, $result->getUsage()->getInputTokens());
        self::assertSame(12, $result->getUsage()->getOutputTokens());
        self::assertSame(CoreReasonInterface::ANSWERS, $this->onlyRecord()->getReason());
        self::assertSame(Outcome::Malformed, $this->onlyRecord()->getOutcome());
    }

    public function testAnAnswerToAQuestionThatWasNotAskedIsMalformed(): void
    {
        $this->fixture->decisionProtocol->script = [new LooseDecisionResult(
            Outcome::Answered,
            $this->fixture->thresholds,
            new Usage(80, 12, 1),
            [
                'is_complaint' => new YesNoAnswer('is_complaint', 0.9),
                'category' => new ChoiceAnswer('category', ['delivery' => 0.7]),
                'not_asked' => new YesNoAnswer('not_asked', 0.5),
            ]
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::ANSWERS, $this->onlyRecord()->getReason());
    }

    public function testAnAnswerNamingAnOptionThatWasNotOfferedIsMalformed(): void
    {
        $this->fixture->decisionProtocol->script = [new LooseDecisionResult(
            Outcome::Answered,
            $this->fixture->thresholds,
            new Usage(80, 12, 1),
            [
                'is_complaint' => new YesNoAnswer('is_complaint', 0.9),
                'category' => new ChoiceAnswer('category', ['pricing' => 0.7]),
            ]
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::OPTION, $this->onlyRecord()->getReason());
    }

    public function testAnAnswerBuiltForAnotherRequestIsMalformed(): void
    {
        $other = (new DecisionRequestFactory())->create('Another text.', [
            (new QuestionFactory())->yesNo('is_complaint', 'Is it a complaint?'),
        ]);
        $this->fixture->decisionProtocol->script = [(new DecisionResultFactory())->answered(
            $other,
            ['is_complaint' => new YesNoAnswer('is_complaint', 0.9)],
            $this->fixture->thresholds,
            new Usage(1, 1, 1),
            'test_provider',
            'test-model',
            false
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
    }

    public function testAnAdapterCannotClaimThatNothingWasSent(): void
    {
        $this->fixture->decisionProtocol->script = [new LooseDecisionResult(
            Outcome::OverBudget,
            $this->fixture->thresholds,
            new Usage(0, 0, 1)
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::OUTCOME, $this->onlyRecord()->getReason());
    }

    public function testATimedOutCallIsRecordedInFull(): void
    {
        $this->fixture->decisionProtocol->script = [(new DecisionResultFactory())->unanswered(
            Outcome::TimedOut,
            $this->fixture->thresholds,
            'other_provider',
            'other-model',
            new Usage(0, 0, 2)
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::TimedOut, $result->getOutcome());
        self::assertSame('test_provider', $result->getProvider(), 'The provider asked, whatever the adapter says.');
        self::assertSame([['test_feature', 1]], $this->fixture->budget->added);
        $record = $this->onlyRecord();
        self::assertSame('test_feature', $record->getFeatureKey());
        self::assertSame(Ability::Decision, $record->getAbility());
        self::assertSame('test_provider', $record->getProviderCode());
        self::assertSame('test-model', $record->getModel());
        self::assertSame(Outcome::TimedOut, $record->getOutcome());
        self::assertSame('', $record->getReason());
        self::assertFalse($record->isEstimated());
        self::assertSame(0, $record->getUsage()->getInputTokens());
        self::assertSame(0, $record->getUsage()->getOutputTokens());
        self::assertSame(2, $record->getUsage()->getRequests());
        self::assertSame(250, $record->getDurationMs());
        self::assertNotNull($record->getRequestText());
        self::assertNull($record->getAnswerText());
    }

    public function testAProviderThatOnlyWritesDecidesThroughTheGeneratedDecisionAndSaysItEstimated(): void
    {
        $this->fixture->writingProtocol->script = [new WritingResult(
            Outcome::Answered,
            new Usage(300, 40, 1),
            '{"is_complaint":0.95,"category":{"delivery":0.8,"quality":0.05}}',
            ['is_complaint' => 0.95, 'category' => ['delivery' => 0.8, 'quality' => 0.05]],
            'test_provider',
            'test-model'
        )];

        $result = $this->fixture->decisionMaker(false, true)->decide('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertTrue($result->isEstimated());
        self::assertSame(0.95, $result->answer('is_complaint')?->probabilityOf('yes'));
        self::assertSame('delivery', $result->answer('category')?->chosen($this->fixture->thresholds));
        self::assertSame(1, $this->fixture->generatedDecisions->built);
        self::assertCount(1, $this->fixture->writingProtocol->requests);
        self::assertTrue($this->onlyRecord()->isEstimated());
    }

    public function testAProviderWithBothAdaptersDecidesThroughItsDecisionAdapter(): void
    {
        $this->fixture->decisionProtocol->script = [$this->answeredBy(new Usage(1, 1, 1))];

        $result = $this->fixture->decisionMaker(true, true)->decide('test_feature', self::request());

        self::assertFalse($result->isEstimated());
        self::assertCount(1, $this->fixture->decisionProtocol->requests);
        self::assertSame([], $this->fixture->writingProtocol->requests);
        self::assertSame(0, $this->fixture->generatedDecisions->built);
    }

    public function testAnAdapterClaimingAnEstimateIsNotBelieved(): void
    {
        $request = self::request();
        $this->fixture->decisionProtocol->script = [new LooseDecisionResult(
            Outcome::Answered,
            $this->fixture->thresholds,
            new Usage(1, 1, 1),
            [
                'is_complaint' => new YesNoAnswer('is_complaint', 0.9),
                'category' => new ChoiceAnswer('category', ['delivery' => 0.7, 'quality' => 0.1]),
            ],
            'test_provider',
            'test-model',
            true
        )];

        $result = $this->fixture->decisionMaker()->decide('test_feature', $request);

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertFalse($result->isEstimated());
    }

    public function testAQuestionTooLargeForASchemaFailsBeforeAnythingIsSent(): void
    {
        $this->fixture->writingProtocol->script = [];
        $request = (new DecisionRequestFactory())->create('A text.', [
            new OversizedChoice('category', 64),
        ]);

        $result = $this->fixture->decisionMaker(false, true)->decide('test_feature', $request);

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::TOO_MANY_OPTIONS, $result->getReason());
        self::assertSame([], $this->fixture->writingProtocol->requests);
        self::assertSame(CoreReasonInterface::TOO_MANY_OPTIONS, $this->onlyRecord()->getReason());
    }

    public function testSettingsThatCannotBeReadEndTheCallAsFailedBeforeAnythingIsSent(): void
    {
        $this->fixture->settings->failure = new LocalizedException(new Phrase('The settings table is gone.'));

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::SETTINGS, $result->getReason());
        self::assertSame(0.85, $result->getThresholds()->getYesAt(), 'Without settings the defaults apply.');
        $this->assertNothingHappened();
        self::assertStringContainsString('The settings table is gone.', $this->fixture->log());
    }

    public function testADailyCountThatCannotBeReachedEndsTheCallAsFailedBeforeAnythingIsSent(): void
    {
        $this->fixture->budget->reserveFailure = new LocalizedException(new Phrase('The count is gone.'));

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::BUDGET, $result->getReason());
        self::assertSame($this->fixture->thresholds, $result->getThresholds());
        self::assertSame([], $this->fixture->decisionProtocol->requests);
        self::assertSame([], $this->fixture->listener->records);
        self::assertStringContainsString('The count is gone.', $this->fixture->log());
    }

    public function testACountThatCannotBeAddedLeavesTheAnswerStanding(): void
    {
        $this->fixture->budget->addFailure = new LocalizedException(new Phrase('The count is gone.'));
        $this->fixture->decisionProtocol->script = [$this->answeredBy(new Usage(1, 1, 3))];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertCount(1, $this->fixture->listener->records);
        self::assertStringContainsString('could not be counted', $this->fixture->log());
    }

    public function testARecordThatCannotBeBuiltIsLoggedAndTheAnswerStands(): void
    {
        $this->fixture->decisionProtocol->script = [$this->answeredBy(new Usage(1, 1, 70000))];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame([], $this->fixture->listener->records);
        self::assertSame([['test_feature', 69999]], $this->fixture->budget->added);
        self::assertStringContainsString('could not be built', $this->fixture->log());
    }

    public function testTheMakerKeepsNothingBetweenCalls(): void
    {
        $maker = $this->fixture->decisionMaker();
        $this->fixture->decisionProtocol->script = [
            $this->answeredBy(new Usage(1, 1, 1)),
            new \RuntimeException('Down.'),
        ];

        $first = $maker->decide('test_feature', self::request());
        $second = $maker->decide('test_feature', self::request());

        self::assertSame(Outcome::Answered, $first->getOutcome());
        self::assertSame(Outcome::Failed, $second->getOutcome());
        self::assertCount(2, $this->fixture->budget->reserved);
        self::assertCount(2, $this->fixture->listener->records);
    }

    /**
     * @param \Closure(Thresholds): (DecisionResultInterface|\Throwable) $step
     * @param Outcome $outcome
     * @param string $reason
     */
    #[DataProvider('reasonedEndings')]
    public function testTheResultAndTheJournalLineCarryTheSameReason(
        \Closure $step,
        Outcome $outcome,
        string $reason
    ): void {
        $this->fixture->decisionProtocol->script = [$step($this->fixture->thresholds)];

        $result = $this->fixture->decisionMaker()->decide('test_feature', self::request());

        self::assertSame($outcome, $result->getOutcome());
        self::assertSame($reason, $result->getReason());
        self::assertSame($outcome, $this->onlyRecord()->getOutcome());
        self::assertSame($reason, $this->onlyRecord()->getReason());
    }

    /**
     * @return array<string, array{0: \Closure(Thresholds):(DecisionResultInterface|\Throwable), 1: Outcome, 2: string}>
     */
    public static function reasonedEndings(): array
    {
        $usage = new Usage(10, 0, 1);

        return [
            'the adapter names why it failed' => [
                static fn (Thresholds $t): DecisionResultInterface => new LooseDecisionResult(
                    Outcome::Failed,
                    $t,
                    $usage,
                    [],
                    'test_provider',
                    'test-model',
                    false,
                    'unauthorized'
                ),
                Outcome::Failed,
                'unauthorized',
            ],
            'the adapter names why it timed out' => [
                static fn (Thresholds $t): DecisionResultInterface => (new DecisionResultFactory())->unanswered(
                    Outcome::TimedOut,
                    $t,
                    'test_provider',
                    'test-model',
                    $usage,
                    'timeout'
                ),
                Outcome::TimedOut,
                'timeout',
            ],
            'the adapter puts a sentence where a code belongs' => [
                static fn (Thresholds $t): DecisionResultInterface => new LooseDecisionResult(
                    Outcome::Failed,
                    $t,
                    $usage,
                    [],
                    'test_provider',
                    'test-model',
                    false,
                    'Invalid key sk-test-credential-7c41 for this account.'
                ),
                Outcome::Failed,
                '',
            ],
            'the adapter throws' => [
                static fn (Thresholds $t): \Throwable => new \RuntimeException('Down.'),
                Outcome::Failed,
                CoreReasonInterface::EXCEPTION,
            ],
            'the adapter claims nothing was sent' => [
                static fn (Thresholds $t): DecisionResultInterface => new LooseDecisionResult(
                    Outcome::NotConfigured,
                    $t,
                    $usage
                ),
                Outcome::Failed,
                CoreReasonInterface::OUTCOME,
            ],
            'the answer misses a question' => [
                static fn (Thresholds $t): DecisionResultInterface => new LooseDecisionResult(
                    Outcome::Answered,
                    $t,
                    $usage,
                    ['is_complaint' => new YesNoAnswer('is_complaint', 0.9)]
                ),
                Outcome::Malformed,
                CoreReasonInterface::ANSWERS,
            ],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forbiddenAreas(): array
    {
        return [
            'storefront' => ['frontend'],
            'REST' => ['webapi_rest'],
            'SOAP' => ['webapi_soap'],
            'GraphQL' => ['graphql'],
        ];
    }

    /**
     * The request every test asks: one yes/no question and one choice
     *
     * @return DecisionRequestInterface
     */
    private static function request(): DecisionRequestInterface
    {
        $questions = new QuestionFactory();

        return (new DecisionRequestFactory())->create('The parcel arrived two weeks late.', [
            $questions->yesNo('is_complaint', 'Is it a complaint?'),
            $questions->choice('category', 'Which category?', [
                'delivery' => 'About shipping.',
                'quality' => 'About the product.',
            ]),
        ]);
    }

    /**
     * An adapter step that answers the request it is handed
     *
     * @param Usage $usage
     * @return \Closure(DecisionRequestInterface): DecisionResultInterface
     */
    private function answeredBy(Usage $usage): \Closure
    {
        $thresholds = $this->fixture->thresholds;

        return static fn (DecisionRequestInterface $request): DecisionResultInterface =>
            (new DecisionResultFactory())->answered(
                $request,
                [
                    'is_complaint' => new YesNoAnswer('is_complaint', 0.9),
                    'category' => new ChoiceAnswer('category', ['delivery' => 0.7, 'quality' => 0.1]),
                ],
                $thresholds,
                $usage,
                'test_provider',
                'test-model',
                false
            );
    }

    /**
     * Nothing was reserved, sent or told
     *
     * @return void
     */
    private function assertNothingHappened(): void
    {
        self::assertSame([], $this->fixture->budget->reserved);
        self::assertSame([], $this->fixture->budget->added);
        self::assertSame([], $this->fixture->decisionProtocol->requests);
        self::assertSame([], $this->fixture->writingProtocol->requests);
        self::assertSame([], $this->fixture->listener->records);
    }

    /**
     * The one record the listener was told of
     *
     * @return CallRecordInterface
     */
    private function onlyRecord(): CallRecordInterface
    {
        self::assertCount(1, $this->fixture->listener->records, 'Expected exactly one record.');

        return $this->fixture->listener->records[0];
    }
}
