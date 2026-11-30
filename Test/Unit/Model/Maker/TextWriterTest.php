<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\LooseWritingResult;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingResultFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The text writer against fakes of every port: what it sends, what it returns, what it counts and whom it tells
 */
class TextWriterTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var MakerFixture
     */
    private MakerFixture $fixture;

    protected function setUp(): void
    {
        $this->fixture = new MakerFixture('writing');
    }

    public function testAnAnsweredWritingIsCheckedCountedToldAndReturned(): void
    {
        $request = self::schemaRequest();
        $this->fixture->writingProtocol->script = [(new WritingResultFactory())->answered(
            '{"purpose":"About shipping."}',
            ['purpose' => 'About shipping.'],
            new Usage(200, 20, 1),
            'test_provider',
            'answered-model'
        )];

        $result = $this->fixture->textWriter()->write('test_feature', $request);

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('{"purpose":"About shipping."}', $result->getText());
        self::assertSame(['purpose' => 'About shipping.'], $result->getData());
        self::assertSame('test_provider', $result->getProvider());
        self::assertSame('answered-model', $result->getModel());
        self::assertSame([$request], $this->fixture->writingProtocol->requests);
        self::assertSame([['test_feature', MakerFixture::DAILY_LIMIT]], $this->fixture->budget->reserved);

        $record = $this->onlyRecord();
        self::assertSame('test_feature', $record->getFeatureKey());
        self::assertSame(Ability::Writing, $record->getAbility());
        self::assertSame('test_provider', $record->getProviderCode());
        self::assertSame('answered-model', $record->getModel());
        self::assertSame(Outcome::Answered, $record->getOutcome());
        self::assertSame('', $record->getReason());
        self::assertFalse($record->isEstimated());
        self::assertSame(200, $record->getUsage()->getInputTokens());
        self::assertSame(20, $record->getUsage()->getOutputTokens());
        self::assertSame(1, $record->getUsage()->getRequests());
        self::assertSame(250, $record->getDurationMs());
        self::assertSame(
            '{"instructions":"Summarise the review.","input":"The parcel arrived late."}',
            $record->getRequestText()
        );
        self::assertSame('{"purpose":"About shipping."}', $record->getAnswerText());
    }

    public function testTheRecordSaysWhoAskedAsTheCoreReadsItAndWhatTheCallerSaidItWasAbout(): void
    {
        $this->fixture->actor->code = 'admin';
        $this->fixture->actor->userId = 5;
        $this->fixture->writingProtocol->script = [self::answeredPurpose()];
        $context = new class implements CallContextInterface {
            public function getSubject(): string
            {
                return "_clsk · en → de\nasked by cron";
            }

            /**
             * A consumer's claim of who asked, which nothing reads
             *
             * @return string
             */
            public function getActor(): string
            {
                return 'cron';
            }
        };

        $this->fixture->textWriter()->write('test_feature', self::plainRequest(), $context);

        $record = $this->onlyRecord();
        self::assertSame('admin', $record->getActor());
        self::assertSame(5, $record->getActorUserId());
        self::assertSame('_clsk · en → de asked by cron', $record->getSubject());
    }

    public function testWithoutAContextTheRecordHasNoSubject(): void
    {
        $this->fixture->actor->code = 'cli';
        $this->fixture->writingProtocol->script = [self::answeredPurpose()];

        $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        $record = $this->onlyRecord();
        self::assertSame('cli', $record->getActor());
        self::assertNull($record->getActorUserId());
        self::assertSame('', $record->getSubject());
    }

    public function testWhoAskedThatCannotBeReadIsLoggedAndTheCallIsStillRecorded(): void
    {
        $this->fixture->actor->failure = new \RuntimeException('The session is gone.');
        $this->fixture->writingProtocol->script = [self::answeredPurpose()];

        $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        $record = $this->onlyRecord();
        self::assertSame('', $record->getActor());
        self::assertNull($record->getActorUserId());
        self::assertStringContainsString('Who asked an AI call could not be read', $this->fixture->log());
    }

    public function testARequestAskingForMoreThanTheLongestAnswerReachesTheAdapterCappedAtIt(): void
    {
        $this->fixture->limits->outputCeiling = 400;
        $request = (new WritingRequestFactory())->create(
            'Summarise the review.',
            'The parcel arrived late.',
            self::schemaRequest()->getSchema(),
            2000
        );
        $this->fixture->writingProtocol->script = [self::answeredPurpose()];

        $result = $this->fixture->textWriter()->write('test_feature', $request);

        self::assertSame(Outcome::Answered, $result->getOutcome());
        $sent = $this->fixture->writingProtocol->requests;
        self::assertCount(1, $sent);
        self::assertNotSame($request, $sent[0]);
        self::assertSame(400, $sent[0]->getMaxOutputTokens());
        self::assertSame($request->getInstructions(), $sent[0]->getInstructions());
        self::assertSame($request->getInput(), $sent[0]->getInput());
        self::assertSame($request->getSchema(), $sent[0]->getSchema());
        self::assertSame(2000, $request->getMaxOutputTokens());
        self::assertSame(
            '{"instructions":"Summarise the review.","input":"The parcel arrived late."}',
            $this->onlyRecord()->getRequestText()
        );
        self::assertSame('{"purpose":"About shipping."}', $this->onlyRecord()->getAnswerText());
    }

    public function testARequestAskingForLessThanTheLongestAnswerKeepsItsOwnCap(): void
    {
        $this->fixture->limits->outputCeiling = 400;
        $request = (new WritingRequestFactory())->create(
            'Summarise the review.',
            'The parcel arrived late.',
            self::schemaRequest()->getSchema(),
            150
        );
        $this->fixture->writingProtocol->script = [self::answeredPurpose()];

        $this->fixture->textWriter()->write('test_feature', $request);

        self::assertSame([$request], $this->fixture->writingProtocol->requests);
        self::assertSame(150, $this->fixture->writingProtocol->requests[0]->getMaxOutputTokens());
    }

    public function testAFeatureThatIsOffSendsNothingAndTellsNobody(): void
    {
        $this->fixture->setSettings(false, true);

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Off, $result->getOutcome());
        self::assertSame('feature_off', $result->getReason());
        $this->assertNothingHappened();
    }

    public function testWhileTheModuleIsOffACallSaysSoAndSendsNothing(): void
    {
        $this->fixture->setSettings(false, false);
        $this->fixture->settings->stop = FeatureState::ModuleOff;

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Off, $result->getOutcome());
        self::assertSame('module_off', $result->getReason());
        $this->assertNothingHappened();
    }

    public function testAProviderThatRefusedTheKeyIsNotConfiguredSendsNothingAndTellsNobody(): void
    {
        $this->fixture->setSettings(true, false);
        $this->fixture->settings->stop = FeatureState::KeyRefused;

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        self::assertSame('credential_refused', $result->getReason());
        self::assertSame('', $result->getProvider());
        $this->assertNothingHappened();
    }

    public function testAFeatureWithoutAConnectionIsNotConfigured(): void
    {
        $this->fixture->setSettings(true, false);

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        $this->assertNothingHappened();
    }

    public function testAProviderWhoseProtocolOnlyDecidesIsNotConfigured(): void
    {
        $result = $this->fixture->textWriter(true, false)->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::NotConfigured, $result->getOutcome());
        $this->assertNothingHappened();
        self::assertSame([], $this->fixture->decisionProtocol->requests);
    }

    public function testAFeatureOverItsLimitSendsNothingAndTellsNobody(): void
    {
        $this->fixture->budget->allows = false;

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::OverBudget, $result->getOutcome());
        self::assertCount(1, $this->fixture->budget->reserved);
        self::assertSame([], $this->fixture->writingProtocol->requests);
        self::assertSame([], $this->fixture->listener->records);
    }

    public function testACallInTheStorefrontThrowsBeforeTheFeatureIsLookedUp(): void
    {
        $this->fixture->area->forbiddenArea = 'frontend';

        $this->expectException(ForbiddenAreaException::class);

        try {
            $this->fixture->textWriter()->write('not_registered', self::plainRequest());
        } finally {
            self::assertSame(0, $this->fixture->settings->reads);
            $this->assertNothingHappened();
        }
    }

    public function testADecisionFeatureCannotBeAskedToWrite(): void
    {
        $fixture = new MakerFixture('decision');

        self::assertRequestRefused(
            InvalidRequestException::REASON_ABILITY,
            static fn (): WritingResultInterface => $fixture->textWriter()->write('test_feature', self::plainRequest())
        );
    }

    public function testWhateverTheAdapterThrowsBecomesFailedAndIsLoggedWithoutTheCredential(): void
    {
        $this->fixture->writingProtocol->script = [
            new \RuntimeException('Bearer ' . MakerFixture::CREDENTIAL . ' was refused.'),
        ];

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('', $result->getText());
        self::assertSame(CoreReasonInterface::EXCEPTION, $result->getReason());
        self::assertSame(CoreReasonInterface::EXCEPTION, $this->onlyRecord()->getReason());
        self::assertNull($this->onlyRecord()->getAnswerText());
        self::assertStringContainsString('Bearer [redacted] was refused.', $this->fixture->log());
        self::assertStringNotContainsString(MakerFixture::CREDENTIAL, $this->fixture->log());
    }

    public function testDataThatBreaksTheSchemaIsMalformedAndKeepsItsUsage(): void
    {
        $this->fixture->writingProtocol->script = [new LooseWritingResult(
            Outcome::Answered,
            new Usage(90, 15, 1),
            '{"purpose":3}',
            ['purpose' => 3]
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::schemaRequest());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame('', $result->getText());
        self::assertNull($result->getData());
        self::assertSame(90, $result->getUsage()->getInputTokens());
        self::assertSame(15, $result->getUsage()->getOutputTokens());
        self::assertSame(CoreReasonInterface::SCHEMA, $result->getReason());
        self::assertSame(CoreReasonInterface::SCHEMA, $this->onlyRecord()->getReason());
    }

    public function testNoDataForASchemaIsMalformed(): void
    {
        $this->fixture->writingProtocol->script = [new LooseWritingResult(
            Outcome::Answered,
            new Usage(90, 15, 1),
            'About shipping.'
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::schemaRequest());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::SCHEMA, $this->onlyRecord()->getReason());
    }

    public function testAnEmptyTextIsMalformed(): void
    {
        $this->fixture->writingProtocol->script = [new LooseWritingResult(
            Outcome::Answered,
            new Usage(90, 0, 1)
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame(90, $result->getUsage()->getInputTokens());
        self::assertSame(CoreReasonInterface::EMPTY_TEXT, $result->getReason());
        self::assertSame(CoreReasonInterface::EMPTY_TEXT, $this->onlyRecord()->getReason());
    }

    public function testWithoutASchemaTheResultCarriesNoData(): void
    {
        $this->fixture->writingProtocol->script = [new LooseWritingResult(
            Outcome::Answered,
            new Usage(1, 1, 1),
            'About shipping.',
            ['smuggled' => true]
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame('About shipping.', $result->getText());
        self::assertNull($result->getData());
    }

    public function testARefusalByTheModelIsReturnedAndTold(): void
    {
        $this->fixture->writingProtocol->script = [(new WritingResultFactory())->unanswered(
            Outcome::Refused,
            'test_provider',
            'test-model',
            new Usage(40, 5, 1)
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Refused, $result->getOutcome());
        self::assertSame(40, $result->getUsage()->getInputTokens());
        self::assertSame(Outcome::Refused, $this->onlyRecord()->getOutcome());
    }

    public function testAnAdaptersReasonReachesTheResultAndTheJournalLine(): void
    {
        $this->fixture->writingProtocol->script = [(new WritingResultFactory())->unanswered(
            Outcome::Failed,
            'test_provider',
            'test-model',
            new Usage(0, 0, 1),
            'rate_limited'
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame('rate_limited', $result->getReason());
        self::assertSame('rate_limited', $this->onlyRecord()->getReason());
    }

    public function testAReasonThatIsNoCodeIsDroppedAndTheOutcomeStands(): void
    {
        $this->fixture->writingProtocol->script = [new LooseWritingResult(
            Outcome::Refused,
            new Usage(5, 0, 1),
            '',
            null,
            'test_provider',
            'test-model',
            'I cannot help with that.'
        )];

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Refused, $result->getOutcome());
        self::assertSame('', $result->getReason());
        self::assertSame('', $this->onlyRecord()->getReason());
    }

    public function testSettingsThatCannotBeReadEndTheCallAsFailedWithTheirReason(): void
    {
        $this->fixture->settings->failure = new \RuntimeException('The settings table is gone.');

        $result = $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::SETTINGS, $result->getReason());
        $this->assertNothingHappened();
    }

    /**
     * @param int $requests
     * @param list<array{0: string, 1: int}> $added
     */
    #[DataProvider('requestCounts')]
    public function testEveryRequestBeyondTheReservedOneIsAddedToTheCount(int $requests, array $added): void
    {
        $this->fixture->writingProtocol->script = [(new WritingResultFactory())->answered(
            'About shipping.',
            null,
            new Usage(10, 10, $requests),
            'test_provider',
            'test-model'
        )];

        $this->fixture->textWriter()->write('test_feature', self::plainRequest());

        self::assertCount(1, $this->fixture->budget->reserved);
        self::assertSame($added, $this->fixture->budget->added);
        self::assertSame($requests, $this->onlyRecord()->getUsage()->getRequests());
    }

    /**
     * @return array<string, array{0: int, 1: list<array{0: string, 1: int}>}>
     */
    public static function requestCounts(): array
    {
        return [
            'one request: the reserved attempt' => [1, []],
            'two requests: one more' => [2, [['test_feature', 1]]],
            'five requests: four more' => [5, [['test_feature', 4]]],
            'no request reported: nothing more' => [0, []],
        ];
    }

    /**
     * A request for free text
     *
     * @return WritingRequestInterface
     */
    private static function plainRequest(): WritingRequestInterface
    {
        return (new WritingRequestFactory())->create('Summarise the review.', 'The parcel arrived late.');
    }

    /**
     * An answer that matches the schema of schemaRequest()
     *
     * @return WritingResultInterface
     */
    private static function answeredPurpose(): WritingResultInterface
    {
        return (new WritingResultFactory())->answered(
            '{"purpose":"About shipping."}',
            ['purpose' => 'About shipping.'],
            new Usage(200, 20, 1),
            'test_provider',
            'answered-model'
        );
    }

    /**
     * A request whose answer must match a schema
     *
     * @return WritingRequestInterface
     */
    private static function schemaRequest(): WritingRequestInterface
    {
        return (new WritingRequestFactory())->create('Summarise the review.', 'The parcel arrived late.', [
            'type' => 'object',
            'properties' => ['purpose' => ['type' => 'string']],
            'required' => ['purpose'],
            'additionalProperties' => false,
        ]);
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
