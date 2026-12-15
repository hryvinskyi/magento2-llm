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
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Journal\CallJournal;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Hryvinskyi\Llm\Model\Transport\Redactor;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\CallStore;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\JournalSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the journal stores of a call under each setting, and that a failed write never reaches the caller
 */
class CallJournalTest extends TestCase
{
    private const CREDENTIAL = 'sk-test-credential-77aa';

    /**
     * @var CallStore
     */
    private CallStore $store;
    /**
     * @var JournalSettings
     */
    private JournalSettings $settings;
    /**
     * @var Logger
     */
    private Logger $logger;
    /**
     * @var Clock
     */
    private Clock $clock;

    protected function setUp(): void
    {
        $this->store = new CallStore();
        $this->settings = new JournalSettings();
        $this->logger = new Logger();
        $this->clock = new Clock(1767225599);
    }

    public function testEveryCountAndNameIsWrittenWithTheMomentInUtc(): void
    {
        $this->journal()->onCall($this->call(Outcome::Answered));

        $line = $this->onlyLine();
        self::assertSame('2025-12-31 23:59:59', $this->store->lines[0]['createdAt']);
        self::assertSame('test_feature', $line->getFeatureKey());
        self::assertSame(Ability::Writing, $line->getAbility());
        self::assertSame(Outcome::Answered, $line->getOutcome());
        self::assertSame('test_provider', $line->getProviderCode());
        self::assertSame('test-model', $line->getModel());
        self::assertSame(3, $line->getUsage()->getRequests());
        self::assertSame(120, $line->getUsage()->getInputTokens());
        self::assertSame(40, $line->getUsage()->getOutputTokens());
        self::assertSame(1500, $line->getDurationMs());
        self::assertTrue($line->isEstimated());
    }

    public function testTextsAreDroppedWhileTheSettingIsOff(): void
    {
        $this->journal()->onCall($this->call(Outcome::Answered));

        self::assertNull($this->onlyLine()->getRequestText());
        self::assertNull($this->onlyLine()->getAnswerText());
    }

    public function testBothTextsOfAnAnsweredCallAreKeptWhenTheSettingIsOn(): void
    {
        $this->settings->keepTexts = true;

        $this->journal()->onCall($this->call(Outcome::Answered));

        self::assertSame('What was asked.', $this->onlyLine()->getRequestText());
        self::assertSame('What was answered.', $this->onlyLine()->getAnswerText());
    }

    #[DataProvider('unanswered')]
    public function testTheAnswerTextOfACallThatWasNotAnsweredIsNeverKept(Outcome $outcome): void
    {
        $this->settings->keepTexts = true;

        $this->journal()->onCall($this->call($outcome, 'test_code'));

        self::assertSame('What was asked.', $this->onlyLine()->getRequestText());
        self::assertNull($this->onlyLine()->getAnswerText());
        self::assertSame('test_code', $this->onlyLine()->getReason());
    }

    /**
     * @return array<string, array{0: Outcome}>
     */
    public static function unanswered(): array
    {
        return [
            'timed out' => [Outcome::TimedOut],
            'failed' => [Outcome::Failed],
            'malformed' => [Outcome::Malformed],
            'refused' => [Outcome::Refused],
        ];
    }

    public function testAStoredCredentialIsTakenOutOfEveryText(): void
    {
        $this->settings->keepTexts = true;

        $this->journal()->onCall($this->call(
            Outcome::Answered,
            '',
            'Asked with ' . self::CREDENTIAL . '.',
            'Answered with ' . rawurlencode(self::CREDENTIAL) . '.'
        ));

        self::assertSame('Asked with [redacted].', $this->onlyLine()->getRequestText());
        self::assertSame('Answered with [redacted].', $this->onlyLine()->getAnswerText());
    }

    public function testAReasonThatQuotesACredentialIsWrittenEmpty(): void
    {
        $journal = $this->journal('test_code_secret');

        $journal->onCall($this->call(Outcome::Failed, 'x_test_code_secret'));

        self::assertSame('', $this->onlyLine()->getReason());
    }

    public function testTheConversationJournalRedactsEscapedSecretsInValuesAndMemberNames(): void
    {
        $this->settings->keepTexts = true;
        $secret = 'sk-test-"quoted\\credential';
        $journal = $this->journal($secret);
        $json = json_encode(
            ['input' => (object) [$secret => ['Value: ' . $secret], 'empty' => (object) []]],
            JSON_THROW_ON_ERROR
        );

        $journal->onCall($this->call(
            Outcome::Answered,
            requestText: $json,
            answerText: $json,
            ability: Ability::Conversation
        ));

        self::assertSame(
            '{"input":{"[redacted]":["Value: [redacted]"],"empty":{}}}',
            $this->onlyLine()->getRequestText()
        );
    }

    public function testATruncatedConversationRequestKeepsUsageAndTheRedactedAnswer(): void
    {
        $this->settings->keepTexts = true;
        $request = json_encode(
            ['content' => self::CREDENTIAL . str_repeat('a', CallRecordInterface::MAX_TEXT_BYTES)],
            JSON_THROW_ON_ERROR
        );
        $answer = json_encode(['content' => self::CREDENTIAL], JSON_THROW_ON_ERROR);

        $this->journal()->onCall($this->call(
            Outcome::Answered,
            requestText: $request,
            answerText: $answer,
            ability: Ability::Conversation
        ));

        $line = $this->onlyLine();
        self::assertSame(120, $line->getUsage()->getInputTokens());
        self::assertNull($line->getRequestText());
        self::assertSame('{"content":"[redacted]"}', $line->getAnswerText());
    }

    public function testAMalformedConversationAnswerIsOmittedEvenWithoutACredential(): void
    {
        $this->settings->keepTexts = true;

        $this->journal('')->onCall($this->call(
            Outcome::Answered,
            requestText: '{"content":"Asked."}',
            answerText: '{"content":',
            ability: Ability::Conversation
        ));

        $line = $this->onlyLine();
        self::assertSame('{"content":"Asked."}', $line->getRequestText());
        self::assertNull($line->getAnswerText());
    }

    public function testTheCostIsWrittenAsTheRecordCarriesIt(): void
    {
        $this->journal()->onCall((new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::TimedOut,
            (new UsageFactory())->create(0, 0, 1),
            20000,
            'test_provider',
            'test-model',
            'timeout',
            false,
            null,
            null,
            45000,
            true,
            PriceSource::Manual
        ));

        $line = $this->onlyLine();
        self::assertSame(45000, $line->getCostNano());
        self::assertTrue($line->isCostEstimated());
        self::assertSame(PriceSource::Manual, $line->getCostSource());
    }

    public function testAnUnpricedCallIsWrittenWithoutACost(): void
    {
        $this->journal()->onCall((new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::Answered,
            (new UsageFactory())->create(10, 5, 1),
            300,
            'test_provider',
            'test-model'
        ));

        $line = $this->onlyLine();
        self::assertNull($line->getCostNano());
        self::assertFalse($line->isCostEstimated());
        self::assertNull($line->getCostSource());
    }

    public function testWhoAskedAndTheSubjectAreWrittenTheSubjectWithoutACredential(): void
    {
        $this->journal()->onCall((new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            Outcome::Answered,
            (new UsageFactory())->create(10, 5, 1),
            300,
            'test_provider',
            'test-model',
            '',
            false,
            null,
            null,
            null,
            false,
            null,
            'admin',
            7,
            'Banner message · en → de · ' . self::CREDENTIAL
        ));

        $line = $this->onlyLine();
        self::assertSame('admin', $line->getActor());
        self::assertSame(7, $line->getActorUserId());
        self::assertSame('Banner message · en → de · [redacted]', $line->getSubject());
    }

    public function testAStoreThatThrowsNeverReachesTheCallerAndIsLoggedAsCritical(): void
    {
        $this->store->failure = new \RuntimeException('The table is gone.');

        $this->journal()->onCall($this->call(Outcome::Answered));

        self::assertCount(1, $this->logger->lines);
        self::assertStringStartsWith('critical ', $this->logger->lines[0]);
        self::assertStringContainsString('"feature":"test_feature"', $this->logger->lines[0]);
        self::assertStringNotContainsString(self::CREDENTIAL, $this->logger->lines[0]);
    }

    public function testAnErrorIsCaughtLikeAnException(): void
    {
        $this->store->failure = new \Error('Something broke.');

        $this->journal()->onCall($this->call(Outcome::Failed));

        self::assertCount(1, $this->logger->lines);
        self::assertSame([], $this->store->lines);
    }

    private function journal(string $credential = self::CREDENTIAL): CallJournal
    {
        $providers = new ProviderRegistry(new ProviderFactory(), [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://llm.test.example',
                'default_model' => 'test-model',
            ],
            'test_other' => [
                'label' => 'Test other',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://other.test.example',
                'default_model' => 'other-model',
            ],
        ]);

        return new CallJournal(
            $this->store,
            $this->settings,
            new CallRecordFactory(),
            new Redactor(),
            new StoredCredentials($providers, (new ProviderSettings())->set('test_other', $credential)),
            $this->clock,
            new UtcCalendar(),
            $this->logger
        );
    }

    private function call(
        Outcome $outcome,
        string $reason = '',
        string $requestText = 'What was asked.',
        string $answerText = 'What was answered.',
        Ability $ability = Ability::Writing
    ): CallRecordInterface {
        return (new CallRecordFactory())->create(
            'test_feature',
            $ability,
            $outcome,
            (new UsageFactory())->create(120, 40, 3),
            1500,
            'test_provider',
            'test-model',
            $reason,
            true,
            $requestText,
            $answerText
        );
    }

    private function onlyLine(): CallRecordInterface
    {
        self::assertCount(1, $this->store->lines, 'Expected exactly one journal line.');

        return $this->store->lines[0]['call'];
    }
}
