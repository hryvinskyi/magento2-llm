<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Connection\ConnectionResolver;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Connection\ConnectionTester;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Model\Connection\ModelLister;
use Hryvinskyi\Llm\Model\Connection\ProbePool;
use Hryvinskyi\Llm\Model\Connection\Prober;
use Hryvinskyi\Llm\Model\Connection\TestRequests;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionProbe;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionTestResultFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpExchangeFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpTransport;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelListing;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderStatusFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A stored credential goes only where it is bound, a typed one where it was typed for, and the answer is a
 * reason, never what the endpoint answered; a protocol that lists its models is tested by its listing, without a
 * model
 */
class ConnectionTesterTest extends TestCase
{
    private const KEY = 'sk-test-credential-5f3a';
    private const TYPED_KEY = 'sk-typed-credential-91c4';
    private const DEFAULT = 'https://llm.test.example';
    private const OTHER = 'https://other.test.example';
    private const CUSTOM = 'https://models.test.example';

    /**
     * @var ModelListing
     */
    private ModelListing $listing;

    /**
     * @var ProviderSettings
     */
    private ProviderSettings $settings;

    /**
     * @var HttpTransport
     */
    private HttpTransport $transport;

    /**
     * @var CallLimits
     */
    private CallLimits $limits;

    /**
     * @var ProviderHealthStore
     */
    private ProviderHealthStore $health;

    /**
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->limits = new CallLimits();
        $this->health = new ProviderHealthStore();
        $this->logger = new Logger();
        $this->settings = new ProviderSettings();
        $this->transport = new HttpTransport((new HttpExchangeFactory())->delivered(200, '{"data":[]}', [], 1, ''));
        $this->listing = new ModelListing([ModelListing::page(['model-a', 'bad model', 'model-b'])]);
    }

    public function testAPassedTestOfTheStoredSettingsEndsThePause(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';

        $result = $this->tester()->test('test_provider');

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertCount(1, $this->transport->sent);
        self::assertSame([], $this->health->rows);
    }

    public function testAPassedListingOfTheStoredSettingsEndsThePause(): void
    {
        $this->settings->set('test_custom', self::KEY, self::CUSTOM, '', self::CUSTOM);
        $this->health->rows['test_custom'] = '2026-03-15 09:05:00';

        self::assertSame(ConnectionTestReason::Ok, $this->tester()->test('test_custom')->getReason());
        self::assertSame([], $this->health->rows);
    }

    /**
     * @param array{0: string, 1: string} $typed the endpoint and the key typed with the test
     */
    #[DataProvider('typedTests')]
    public function testAPassedTestWithSomethingTypedLeavesThePause(array $typed): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';

        $result = $this->tester()->test('test_provider', $typed[0], $typed[1]);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertSame([], $this->health->writes);
    }

    /**
     * @return array<string, array{0: array{0: string, 1: string}}>
     */
    public static function typedTests(): array
    {
        return [
            'a typed key' => [['', self::TYPED_KEY]],
            'a typed endpoint' => [[self::DEFAULT . '/v2', '']],
            'both' => [[self::DEFAULT . '/v2', self::TYPED_KEY]],
        ];
    }

    public function testAFailedTestNeverStartsAPause(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->transport->answerWith((new HttpExchangeFactory())->delivered(401, '{}', [], 1, ''));

        self::assertSame(ConnectionTestReason::Unauthorized, $this->tester()->test('test_provider')->getReason());
        self::assertSame([], $this->health->writes);
    }

    public function testAFailedOrRefusedTestNeverEndsAPause(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';
        $this->transport->answerWith((new HttpExchangeFactory())->delivered(401, '{}', [], 1, ''));
        $this->tester()->test('test_provider');
        $this->settings->set('test_provider');

        $refused = $this->tester()->test('test_provider');

        self::assertSame(ConnectionTestReason::NotConfigured, $refused->getReason());
        self::assertSame(['test_provider' => '2026-03-15 09:05:00'], $this->health->rows);
    }

    public function testAPauseThatCannotBeEndedIsLoggedAndTheAnswerStands(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->failure = new \RuntimeException('The table is gone.');

        $result = $this->tester()->test('test_provider');

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertCount(1, $this->logger->lines);
        self::assertStringContainsString('could not end the provider\'s pause', $this->logger->lines[0]);
        self::assertStringNotContainsString(self::KEY, $this->logger->lines[0]);
    }

    public function testAProbeIsSentWithTheTestsTimeout(): void
    {
        $this->settings->set('test_provider', self::KEY);

        $this->tester()->test('test_provider');

        self::assertCount(1, $this->transport->sent);
        self::assertSame(ConnectionTester::TOTAL_SECONDS, $this->transport->sent[0]->getTotalSeconds());
        self::assertSame('test-model', $this->transport->sent[0]->getConnection()->getModel());
    }

    /**
     * @param int $setting
     */
    #[DataProvider('allowedTimeouts')]
    public function testEveryAllowedTimeoutSettingLeavesTheTestsOwnTenSeconds(int $setting): void
    {
        $this->limits->timeoutSeconds = $setting;
        $this->settings->set('test_provider', self::KEY);

        $this->tester()->test('test_provider');
        $this->tester()->test('test_custom', self::OTHER . '/v1', self::TYPED_KEY);

        self::assertCount(2, $this->transport->sent);
        self::assertSame($setting, $this->transport->sent[0]->getConnection()->getTimeoutSeconds());
        self::assertSame(10, ConnectionTester::TOTAL_SECONDS);
        self::assertSame(ConnectionTester::TOTAL_SECONDS, $this->transport->sent[0]->getTotalSeconds());
        self::assertSame(ConnectionTester::TOTAL_SECONDS, $this->transport->sent[1]->getTotalSeconds());
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function allowedTimeouts(): array
    {
        return ['10 seconds' => [10], '20 seconds' => [20], '60 seconds' => [60]];
    }

    public function testAProbedResultNamesTheOriginItWentToAndListsNothing(): void
    {
        $this->settings->set('test_provider', self::KEY);

        $result = $this->tester()->test('test_provider');

        self::assertSame(self::DEFAULT, $result->getOrigin());
        self::assertFalse($result->isListed());
        self::assertSame([], $result->getModels());
    }

    public function testAProviderWithoutAModelIsTestedByItsListing(): void
    {
        $result = $this->tester()->test('test_custom', self::OTHER . '/v1', self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertTrue($result->isListed());
        self::assertSame(['model-a', 'model-b'], $result->getModels());
        self::assertSame(self::OTHER, $result->getOrigin());
        self::assertNull($result->getRefusal());
        self::assertSame([''], $this->listing->cursors);
        self::assertCount(1, $this->transport->sent);
        $request = $this->transport->sent[0];
        self::assertSame(self::OTHER . '/v1', $request->getConnection()->getEndpoint());
        self::assertSame(self::TYPED_KEY, $request->getConnection()->getCredential());
        self::assertSame('', $request->getConnection()->getModel(), 'A listing sends no model.');
        self::assertSame(ConnectionTester::TOTAL_SECONDS, $request->getTotalSeconds());
    }

    public function testAStoredModelThatIsNotAModelNameDoesNotStopAListing(): void
    {
        $this->settings->set('test_custom', self::KEY, self::CUSTOM, 'not a model name', self::CUSTOM);

        $result = $this->tester()->test('test_custom');

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertSame(self::CUSTOM, $result->getOrigin());
        self::assertSame('', $this->transport->sent[0]->getConnection()->getModel());
    }

    public function testAStoredKeyIsNotListedAtATypedEndpointOfAnotherOrigin(): void
    {
        $this->settings->set('test_custom', self::KEY, self::CUSTOM, '', self::CUSTOM);

        $result = $this->tester()->test('test_custom', self::OTHER);

        self::assertSame(ConnectionTestReason::CredentialRequired, $result->getReason());
        self::assertSame(ConnectionRefusal::OriginMismatch, $result->getRefusal());
        self::assertSame(self::OTHER, $result->getOrigin());
        self::assertFalse($result->isListed());
        self::assertSame([], $this->transport->sent);
        self::assertSame([], $this->listing->cursors);
    }

    public function testAListingWithoutAnEndpointIsNotConfigured(): void
    {
        $result = $this->tester()->test('test_custom', '', self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::NotConfigured, $result->getReason());
        self::assertSame(ConnectionRefusal::NoEndpoint, $result->getRefusal());
        self::assertSame('', $result->getOrigin());
        self::assertSame([], $this->transport->sent);
    }

    public function testAStoredModelHoldingTheKeyStillStopsAListing(): void
    {
        $this->settings->set('test_custom', self::KEY, self::CUSTOM, 'm-' . self::KEY, self::CUSTOM);

        $result = $this->tester()->test('test_custom');

        self::assertSame(ConnectionTestReason::NotConfigured, $result->getReason());
        self::assertSame(ConnectionRefusal::ModelHoldsCredential, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    /**
     * @param int $status
     * @param ConnectionTestReason $reason
     */
    #[DataProvider('listingStatuses')]
    public function testTheListingsFirstAnswerDecidesTheReason(int $status, ConnectionTestReason $reason): void
    {
        $this->transport->answerWith((new HttpExchangeFactory())->delivered($status, 'secret body', [], 1, ''));

        $result = $this->tester()->test('test_custom', self::OTHER, self::TYPED_KEY);

        self::assertSame($reason, $result->getReason());
        self::assertFalse($result->isListed());
        self::assertSame([], $result->getModels());
        self::assertSame([], $this->listing->read, 'An answer other than 2xx is not read.');
        self::assertStringNotContainsString('secret body', print_r($result, true));
    }

    public function testAListingThatTimesOutIsATimeout(): void
    {
        $this->transport->answerWith((new HttpExchangeFactory())->failed(TransportFailure::Timeout, 1, 'detail'));

        $result = $this->tester()->test('test_custom', self::OTHER, self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::Timeout, $result->getReason());
        self::assertFalse($result->isListed());
        self::assertSame(self::OTHER, $result->getOrigin());
    }

    public function testAnUnreadableListIsOkButNotListed(): void
    {
        $this->listing = new ModelListing([]);

        $result = $this->tester()->test('test_custom', self::OTHER, self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertFalse($result->isListed());
        self::assertSame([], $result->getModels());
    }

    /**
     * @return array<string, array{0: int, 1: ConnectionTestReason}>
     */
    public static function listingStatuses(): array
    {
        return [
            'status 401' => [401, ConnectionTestReason::Unauthorized],
            'status 403' => [403, ConnectionTestReason::Unauthorized],
            'status 404' => [404, ConnectionTestReason::NotFound],
            'status 429' => [429, ConnectionTestReason::RateLimited],
            'status 502' => [502, ConnectionTestReason::ServerError],
            'status 418' => [418, ConnectionTestReason::Unexpected],
        ];
    }

    public function testTheStoredProviderIsProbedAtItsEndpointWithItsCredential(): void
    {
        $this->settings->set('test_provider', self::KEY);

        $result = $this->tester()->test('test_provider');

        self::assertTrue($result->isSuccessful());
        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        self::assertNull($result->getRefusal());
        $this->assertSentOnce(self::DEFAULT, self::KEY);
    }

    #[DataProvider('statuses')]
    public function testEachStatusIsReducedToAReason(int $status, ConnectionTestReason $reason): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->transport->answerWith((new HttpExchangeFactory())->delivered($status, 'secret body', [], 1, ''));

        $result = $this->tester()->test('test_provider');

        self::assertSame($reason, $result->getReason());
        self::assertSame($reason === ConnectionTestReason::Ok, $result->isSuccessful());
        self::assertNull($result->getRefusal());
    }

    #[DataProvider('failures')]
    public function testEachTransportFailureIsItsReason(TransportFailure $failure, ConnectionTestReason $reason): void
    {
        $this->settings->set('test_provider', self::KEY);
        $attempts = $failure === TransportFailure::RefusedAddress ? 0 : 1;
        $this->transport->answerWith((new HttpExchangeFactory())->failed($failure, $attempts, 'detail'));

        $result = $this->tester()->test('test_provider');

        self::assertSame($reason, $result->getReason());
        self::assertFalse($result->isSuccessful());
    }

    public function testAProviderWhoseSettingsRefuseAConnectionIsNotConfigured(): void
    {
        $result = $this->tester()->test('test_provider');

        self::assertSame(ConnectionTestReason::NotConfigured, $result->getReason());
        self::assertSame(ConnectionRefusal::NoCredential, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    public function testAnUnknownProviderIsSaidSo(): void
    {
        $result = $this->tester()->test('gone', self::DEFAULT, self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::UnknownProvider, $result->getReason());
        self::assertNull($result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    public function testAProtocolWithoutAProbeIsSaidSoAndNothingIsSent(): void
    {
        $result = $this->tester()->test('test_open');

        self::assertSame(ConnectionTestReason::NoProbe, $result->getReason());
        self::assertSame([], $this->transport->sent);
    }

    public function testAnUnboundStoredKeyIsNotSentToATypedEndpointOfAnotherOrigin(): void
    {
        $this->settings->set('test_provider', self::KEY);

        $result = $this->tester()->test('test_provider', self::OTHER . '/v1');

        self::assertSame(ConnectionTestReason::CredentialRequired, $result->getReason());
        self::assertSame(ConnectionRefusal::UnboundCredential, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    public function testABoundStoredKeyIsNotSentToATypedEndpointOfAnotherOrigin(): void
    {
        $this->settings->set('test_provider', self::KEY, '', '', self::DEFAULT);

        $result = $this->tester()->test('test_provider', self::OTHER);

        self::assertSame(ConnectionTestReason::CredentialRequired, $result->getReason());
        self::assertSame(ConnectionRefusal::OriginMismatch, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    public function testATypedEndpointWithNoKeyStoredOrTypedAsksForAKey(): void
    {
        $result = $this->tester()->test('test_provider', self::OTHER);

        self::assertSame(ConnectionTestReason::CredentialRequired, $result->getReason());
        self::assertSame(ConnectionRefusal::NoCredential, $result->getRefusal());
    }

    public function testAStoredKeyGoesToATypedEndpointOnTheOriginItWasSavedFor(): void
    {
        $this->settings->set('test_provider', self::KEY, '', '', self::OTHER);

        $result = $this->tester()->test('test_provider', self::OTHER . '/v2/');

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        $this->assertSentOnce(self::OTHER . '/v2', self::KEY);
    }

    public function testAnUnboundStoredKeyGoesToATypedEndpointOnTheDeclaredDefault(): void
    {
        $this->settings->set('test_provider', self::KEY, self::OTHER, '', self::OTHER);

        $result = $this->tester()->test('test_provider', self::DEFAULT);

        self::assertSame(ConnectionTestReason::CredentialRequired, $result->getReason(), 'Bound elsewhere.');

        $this->settings->set('test_provider', self::KEY, self::OTHER);
        $result = $this->tester()->test('test_provider', self::DEFAULT . ':443');

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        $this->assertSentOnce(self::DEFAULT . ':443', self::KEY);
    }

    public function testATypedKeyGoesToTheTypedEndpointAndTheStoredOneGoesNowhere(): void
    {
        $this->settings->set('test_provider', self::KEY, '', '', self::DEFAULT);

        $result = $this->tester()->test('test_provider', self::OTHER, self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        $this->assertSentOnce(self::OTHER, self::TYPED_KEY);
    }

    public function testATypedKeyWithoutAnEndpointGoesToTheStoredEndpoint(): void
    {
        $this->settings->set('test_provider', self::KEY, self::OTHER . '/v1', '', self::OTHER);

        $result = $this->tester()->test('test_provider', '', self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::Ok, $result->getReason());
        $this->assertSentOnce(self::OTHER . '/v1', self::TYPED_KEY);
    }

    public function testAKeyOfOnlyWhitespaceIsNotATypedKey(): void
    {
        $this->settings->set('test_provider', self::KEY);

        $result = $this->tester()->test('test_provider', self::OTHER, "  \t");

        self::assertSame(ConnectionTestReason::CredentialRequired, $result->getReason());
        self::assertSame([], $this->transport->sent);
    }

    public function testATypedEndpointThatIsNotAnEndpointIsNotConfigured(): void
    {
        $result = $this->tester()->test('test_provider', 'http://other.test.example', self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::NotConfigured, $result->getReason());
        self::assertSame(ConnectionRefusal::InvalidEndpoint, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    public function testNothingTypedIsStored(): void
    {
        $this->settings->set('test_provider', self::KEY, '', '', self::DEFAULT);
        $before = $this->storedSettings();

        $tester = $this->tester();
        $tester->test('test_provider', self::OTHER, self::TYPED_KEY);
        $tester->test('test_provider', '', self::TYPED_KEY);
        $tester->test('test_provider', self::OTHER);

        self::assertSame($before, $this->storedSettings());
    }

    /**
     * @return array<string, array{0: int, 1: ConnectionTestReason}>
     */
    public static function statuses(): array
    {
        return [
            'status 200' => [200, ConnectionTestReason::Ok],
            'status 204' => [204, ConnectionTestReason::Ok],
            'status 401' => [401, ConnectionTestReason::Unauthorized],
            'status 403' => [403, ConnectionTestReason::Unauthorized],
            'status 404' => [404, ConnectionTestReason::NotFound],
            'status 429' => [429, ConnectionTestReason::RateLimited],
            'status 500' => [500, ConnectionTestReason::ServerError],
            'status 503' => [503, ConnectionTestReason::ServerError],
            'status 302' => [302, ConnectionTestReason::Unexpected],
            'status 400' => [400, ConnectionTestReason::Unexpected],
            'status 418' => [418, ConnectionTestReason::Unexpected],
            'status 100' => [100, ConnectionTestReason::Unexpected],
        ];
    }

    /**
     * @return array<string, array{0: TransportFailure, 1: ConnectionTestReason}>
     */
    public static function failures(): array
    {
        return [
            'refused address' => [TransportFailure::RefusedAddress, ConnectionTestReason::RefusedAddress],
            'connect' => [TransportFailure::Connect, ConnectionTestReason::Connect],
            'timeout' => [TransportFailure::Timeout, ConnectionTestReason::Timeout],
            'too large' => [TransportFailure::TooLarge, ConnectionTestReason::TooLarge],
            'protocol' => [TransportFailure::Protocol, ConnectionTestReason::Protocol],
        ];
    }

    public function testAStoredModelThatHoldsTheStoredKeyIsNotTestedAndNotEchoed(): void
    {
        $this->settings->set('test_provider', self::KEY, '', self::KEY);

        $result = $this->tester()->test('test_provider');

        self::assertSame(ConnectionTestReason::NotConfigured, $result->getReason());
        self::assertSame(ConnectionRefusal::ModelHoldsCredential, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
        self::assertStringNotContainsString(self::KEY, print_r($result, true));
    }

    public function testAKeyTypedWithTheTestThatTheModelHoldsIsNotSent(): void
    {
        $this->settings->set('test_provider', self::KEY, '', 'model-' . self::TYPED_KEY);

        $result = $this->tester()->test('test_provider', self::OTHER, self::TYPED_KEY);

        self::assertSame(ConnectionTestReason::NotConfigured, $result->getReason());
        self::assertSame(ConnectionRefusal::ModelHoldsCredential, $result->getRefusal());
        self::assertSame([], $this->transport->sent);
    }

    public function testAnEmptyKeyNeverRefusesTheModel(): void
    {
        $this->settings->set('test_provider', '', '', 'sk-model-like-name');

        self::assertSame(ConnectionRefusal::NoCredential, $this->tester()->test('test_provider')->getRefusal());
    }

    /**
     * Exactly one probe went out, to the endpoint given, carrying the credential given and no other
     *
     * @param string $endpoint
     * @param string $credential
     * @return void
     */
    private function assertSentOnce(string $endpoint, string $credential): void
    {
        self::assertCount(1, $this->transport->sent);
        $request = $this->transport->sent[0];
        self::assertSame($endpoint, $request->getConnection()->getEndpoint());
        self::assertSame($credential, $request->getConnection()->getCredential());
        self::assertSame(['Authorization' => 'Bearer ' . $credential], $request->getHeaders());
        foreach ([self::KEY, self::TYPED_KEY] as $key) {
            if ($key !== $credential) {
                self::assertStringNotContainsString($key, implode(' ', $request->getHeaders()));
            }
        }
    }

    /**
     * Every stored value of the test provider
     *
     * @return list<string>
     */
    private function storedSettings(): array
    {
        return [
            $this->settings->credential('test_provider'),
            $this->settings->endpoint('test_provider'),
            $this->settings->model('test_provider'),
            $this->settings->boundOrigin('test_provider'),
        ];
    }

    /**
     * The tester over three test providers: one whose protocol has a probe, one whose protocol has none, and one
     * that needs an endpoint and declares no model, whose protocol lists its models
     *
     * @return ConnectionTester
     */
    private function tester(): ConnectionTester
    {
        $providers = new ProviderRegistry(new ProviderFactory(), [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => self::DEFAULT,
                'default_model' => 'test-model',
            ],
            'test_open' => [
                'label' => 'Test open provider',
                'protocol' => 'other_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => 'http://localhost:11434',
                'default_model' => 'local-model',
                'requires_credential' => false,
            ],
            'test_custom' => [
                'label' => 'Test custom endpoint',
                'protocol' => 'listing_protocol',
                'abilities' => ['writing'],
                'requires_endpoint' => true,
            ],
        ]);
        $health = new ProviderHealth($this->health, new Clock(), new UtcCalendar(), new MomentFactory());
        $resolver = new ConnectionResolver(
            $providers,
            $this->settings,
            new EndpointRules(),
            new ConnectionFactory(),
            new ProviderStatusFactory(),
            $this->limits,
            $health,
            new EffectiveModel($this->settings)
        );

        $testRequests = new TestRequests(new HttpRequestFactory());

        return new ConnectionTester(
            $providers,
            $resolver,
            new ProbePool(['test_protocol' => new ConnectionProbe(), 'listing_protocol' => new ConnectionProbe()]),
            new Prober($this->transport, $testRequests),
            new ConnectionTestResultFactory(),
            new ListingPool(['listing_protocol' => $this->listing]),
            new ModelLister($this->transport, $testRequests),
            $health,
            $this->logger
        );
    }
}
