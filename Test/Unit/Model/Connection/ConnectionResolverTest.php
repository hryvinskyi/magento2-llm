<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Protocol\ConnectionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Connection\ConnectionResolver;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Connection\ProviderStatus;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FailingConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderStatusFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A credential goes only to the endpoint it was saved for, and every other reason a provider is not called
 */
class ConnectionResolverTest extends TestCase
{
    private const KEY = 'sk-test-credential-5f3a';
    private const DEFAULT_ORIGIN = 'https://llm.test.example';
    private const OTHER_ORIGIN = 'https://other.test.example';

    /**
     * @var ProviderSettings
     */
    private ProviderSettings $settings;
    /**
     * @var CallLimits
     */
    private CallLimits $limits;
    /**
     * @var ProviderHealthStore
     */
    private ProviderHealthStore $health;

    protected function setUp(): void
    {
        $this->settings = new ProviderSettings();
        $this->limits = new CallLimits();
        $this->health = new ProviderHealthStore();
    }

    public function testAProviderThatRefusedItsKeyIsRefusedAfterEveryOtherCheck(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';

        $status = $this->resolver()->status('test_provider');

        self::assertSame(ConnectionRefusal::CredentialRefused, $status->getRefusal());
        self::assertFalse($status->isUsable());
        self::assertTrue($status->isCredentialSet());
        self::assertSame(self::DEFAULT_ORIGIN, $status->getEndpointOrigin());
        self::assertNull($this->resolver()->connection('test_provider'));
        $this->assertNoCredentialIn($status);
    }

    public function testAnyOtherRefusalOfARefusedProviderComesFirst(): void
    {
        $this->settings->set('test_provider', self::KEY, self::OTHER_ORIGIN . '/v1');
        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';
        $this->health->rows['test_custom'] = '2026-03-15 09:05:00';

        self::assertSame(
            ConnectionRefusal::UnboundCredential,
            $this->resolver()->status('test_provider')->getRefusal()
        );
        self::assertSame(ConnectionRefusal::NoEndpoint, $this->resolver()->status('test_custom')->getRefusal());
    }

    public function testTheCandidatePathsOfATestIgnoreThePause(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';
        $resolver = $this->resolver();

        self::assertTrue($resolver->candidateStatus('test_provider', '')->isUsable());
        self::assertSame(self::KEY, $resolver->candidateConnection('test_provider', '')?->getCredential());
        self::assertTrue($resolver->candidateStatus('test_provider', '', 'sk-typed-credential-0b7e')->isUsable());
        self::assertNotNull($resolver->candidateConnection('test_provider', '', '', false));
    }

    public function testAnotherProvidersPauseAndAClearedPauseStopNothing(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->health->rows['test_custom'] = '2026-03-15 09:05:00';

        self::assertTrue($this->resolver()->status('test_provider')->isUsable());

        $this->health->rows['test_provider'] = '2026-03-15 09:05:00';
        self::assertNull($this->resolver()->connection('test_provider'));
        $this->health->clear('test_provider');
        self::assertNotNull($this->resolver()->connection('test_provider'));
    }

    public function testAConnectionCarriesTheStoresTimeoutAndAProtocolsTimeoutOnlyShortensIt(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $this->limits->timeoutSeconds = 60;

        $connection = $this->resolver()->connection('test_provider');

        self::assertNotNull($connection);
        self::assertSame(60, $connection->getTimeoutSeconds());
        $requests = new HttpRequestFactory();
        self::assertSame(60, $requests->create($connection, HttpMethod::Get, '/v1', [])->getTotalSeconds());
        self::assertSame(15, $requests->create($connection, HttpMethod::Get, '/v1', [], '', 15)->getTotalSeconds());
        self::assertSame(60, $requests->create($connection, HttpMethod::Get, '/v1', [], '', 120)->getTotalSeconds());
    }

    /**
     * @param array{0?: string, 1?: string, 2?: string, 3?: string} $settings credential, endpoint, model, bound origin
     */
    #[DataProvider('cases')]
    public function testEachCaseAnswersWithItsStatus(
        string $providerCode,
        array $settings,
        ?string $modelOverride,
        ?ConnectionRefusal $refusal,
        bool $credentialSet,
        string $boundOrigin,
        string $endpointOrigin
    ): void {
        $this->settings->set($providerCode, ...$settings);
        $resolver = $this->resolver();

        $status = $resolver->status($providerCode, $modelOverride);
        $connection = $resolver->connection($providerCode, $modelOverride);

        self::assertSame($refusal, $status->getRefusal());
        self::assertSame($refusal === null, $status->isUsable());
        self::assertSame($credentialSet, $status->isCredentialSet());
        self::assertSame($boundOrigin, $status->getBoundOrigin());
        self::assertSame($endpointOrigin, $status->getEndpointOrigin());
        self::assertSame($refusal === null, $connection !== null);
        $this->assertNoCredentialIn($status);
    }

    public function testABoundCredentialGoesToTheEndpointItWasSavedFor(): void
    {
        $this->settings->set('test_provider', self::KEY, 'https://llm.test.example/v2/', '', self::DEFAULT_ORIGIN);

        $connection = $this->resolver()->connection('test_provider');

        self::assertNotNull($connection);
        self::assertSame('https://llm.test.example/v2', $connection->getEndpoint());
        self::assertSame('test-model', $connection->getModel());
        self::assertSame(self::KEY, $connection->getCredential());
        self::assertSame('test_provider', $connection->getProvider()->getCode());
    }

    public function testABoundOriginIsComparedTheWayOriginsAreWritten(): void
    {
        $this->settings->set('test_provider', self::KEY, '', '', 'https://LLM.Test.Example:443');

        $status = $this->resolver()->status('test_provider');

        self::assertTrue($status->isUsable());
        self::assertSame(self::DEFAULT_ORIGIN, $status->getBoundOrigin());
    }

    public function testABoundOriginThatIsNotAnOriginMatchesNothing(): void
    {
        $this->settings->set('test_provider', self::KEY, '', '', 'llm.test.example');

        $status = $this->resolver()->status('test_provider');

        self::assertSame(ConnectionRefusal::OriginMismatch, $status->getRefusal());
        self::assertSame('llm.test.example', $status->getBoundOrigin());
    }

    public function testTheModelIsTheOverrideElseTheSettingElseTheDeclaredDefault(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY);
        self::assertSame('test-model', $this->modelOf($resolver, null));
        self::assertSame('test-model', $this->modelOf($resolver, ''));

        $this->settings->set('test_provider', self::KEY, '', 'set-model');
        self::assertSame('set-model', $this->modelOf($resolver, null));
        self::assertSame('feature-model', $this->modelOf($resolver, 'feature-model'));
    }

    public function testAProviderThatRequiresNoCredentialIsNeverHandedTheStoredOne(): void
    {
        $this->settings->set('test_open', self::KEY, self::OTHER_ORIGIN, '', 'https://elsewhere.test.example');

        $connection = $this->resolver()->connection('test_open');

        self::assertNotNull($connection);
        self::assertSame('', $connection->getCredential());
        self::assertSame(self::OTHER_ORIGIN, $connection->getEndpoint());
    }

    public function testAFailureAfterTheCredentialWasReadDoesNotCarryIt(): void
    {
        $this->settings->set('test_provider', self::KEY);
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $this->resolver(new FailingConnectionFactory())->connection('test_provider');
            self::fail('The failing factory was not reached.');
        } catch (\RuntimeException $exception) {
            self::assertStringNotContainsString(self::KEY, (string) $exception);
            self::assertNotContains(self::KEY, $this->argumentsOf($exception));
            self::assertContains('test_provider', $this->argumentsOf($exception), 'The trace carries no arguments.');
        } finally {
            ini_set('zend.exception_ignore_args', $previous === false ? '1' : $previous);
        }
    }

    public function testNothingIsRememberedBetweenCalls(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY);
        self::assertTrue($resolver->status('test_provider')->isUsable());

        $this->settings->set('test_provider', self::KEY, self::OTHER_ORIGIN);

        self::assertSame(ConnectionRefusal::UnboundCredential, $resolver->status('test_provider')->getRefusal());
        self::assertNull($resolver->connection('test_provider'));
    }

    public function testWithoutACandidateTheTestRuleIsTheCallRule(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY, self::OTHER_ORIGIN);

        self::assertSame(
            $resolver->status('test_provider')->getRefusal(),
            $resolver->candidateStatus('test_provider', '')->getRefusal()
        );
        self::assertNull($resolver->candidateConnection('test_provider', ''));

        $this->settings->set('test_provider', self::KEY);
        $connection = $resolver->candidateConnection('test_provider', ' ');
        self::assertNotNull($connection);
        self::assertSame(self::DEFAULT_ORIGIN, $connection->getEndpoint());
        self::assertSame(self::KEY, $connection->getCredential());
    }

    public function testACandidateEndpointIsJudgedByTheOriginRuleForTheStoredCredential(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY, '', '', self::DEFAULT_ORIGIN);

        $elsewhere = $resolver->candidateStatus('test_provider', self::OTHER_ORIGIN . '/v1');
        $home = $resolver->candidateConnection('test_provider', self::DEFAULT_ORIGIN . '/v2/');

        self::assertSame(ConnectionRefusal::OriginMismatch, $elsewhere->getRefusal());
        self::assertSame(self::OTHER_ORIGIN, $elsewhere->getEndpointOrigin());
        self::assertNull($resolver->candidateConnection('test_provider', self::OTHER_ORIGIN . '/v1'));
        self::assertNotNull($home);
        self::assertSame(self::DEFAULT_ORIGIN . '/v2', $home->getEndpoint());
        self::assertSame(self::KEY, $home->getCredential());
        self::assertSame('', $this->settings->endpoint('test_provider'), 'The candidate is not stored.');
    }

    public function testATypedCredentialGoesToTheCandidateEndpointInPlaceOfTheStoredOne(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY, '', '', self::DEFAULT_ORIGIN);

        $status = $resolver->candidateStatus('test_provider', self::OTHER_ORIGIN, 'sk-typed-credential-91c4');
        $connection = $resolver->candidateConnection('test_provider', self::OTHER_ORIGIN, 'sk-typed-credential-91c4');

        self::assertTrue($status->isUsable());
        self::assertNotNull($connection);
        self::assertSame(self::OTHER_ORIGIN, $connection->getEndpoint());
        self::assertSame('sk-typed-credential-91c4', $connection->getCredential());
    }

    public function testACandidateStillMeetsEveryOtherRule(): void
    {
        $resolver = $this->resolver();

        self::assertSame(
            ConnectionRefusal::InvalidEndpoint,
            $resolver->candidateStatus('test_provider', 'http://other.test.example', 'sk-typed-91c4')->getRefusal()
        );
        self::assertSame(
            ConnectionRefusal::NoModel,
            $resolver->candidateStatus('test_custom', self::OTHER_ORIGIN, 'sk-typed-credential-91c4')->getRefusal()
        );
        self::assertSame(
            ConnectionRefusal::UnknownProvider,
            $resolver->candidateStatus('gone', self::OTHER_ORIGIN, 'sk-typed-credential-91c4')->getRefusal()
        );
    }

    public function testATestThatSendsNoModelSkipsTheModelChecksAndCarriesNoModel(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_custom', '', '', 'not a model name');

        self::assertSame(
            ConnectionRefusal::InvalidModel,
            $resolver->candidateStatus('test_custom', self::OTHER_ORIGIN, 'sk-typed-credential-91c4')->getRefusal(),
            'A test that sends a model still needs one.'
        );
        $status = $resolver->candidateStatus('test_custom', self::OTHER_ORIGIN, 'sk-typed-credential-91c4', false);
        $connection = $resolver->candidateConnection(
            'test_custom',
            self::OTHER_ORIGIN,
            'sk-typed-credential-91c4',
            false
        );

        self::assertNull($status->getRefusal());
        self::assertSame(self::OTHER_ORIGIN, $status->getEndpointOrigin());
        self::assertNotNull($connection);
        self::assertSame('', $connection->getModel());
        self::assertSame(self::OTHER_ORIGIN, $connection->getEndpoint());
    }

    public function testATestThatSendsNoModelStillKeepsTheOriginRuleForTheStoredCredential(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_custom', 'sk-test-credential-5f3a', self::DEFAULT_ORIGIN, '', self::DEFAULT_ORIGIN);

        self::assertSame(
            ConnectionRefusal::OriginMismatch,
            $resolver->candidateStatus('test_custom', self::OTHER_ORIGIN, '', false)->getRefusal()
        );
        self::assertNull($resolver->candidateConnection('test_custom', self::OTHER_ORIGIN, '', false));
        $this->settings->set('test_custom');
        self::assertSame(
            ConnectionRefusal::NoEndpoint,
            $resolver->candidateStatus('test_custom', '', 'sk-typed-credential-91c4', false)->getRefusal(),
            'The endpoint checks come before the skipped model checks and stay.'
        );
    }

    public function testATestThatSendsNoModelStillRefusesAStoredModelHoldingTheKey(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_custom', '', '', 'x-sk-typed-credential-91c4');

        self::assertSame(
            ConnectionRefusal::ModelHoldsCredential,
            $resolver->candidateStatus('test_custom', self::OTHER_ORIGIN, 'sk-typed-credential-91c4', false)
                ->getRefusal()
        );
    }

    public function testAProviderThatRequiresNoCredentialIsNotHandedATypedOne(): void
    {
        $connection = $this->resolver()->candidateConnection('test_open', '', 'sk-typed-credential-91c4');

        self::assertNotNull($connection);
        self::assertSame('', $connection->getCredential());
    }

    /**
     * @return array<string, array{
     *     0: string,
     *     1: array{0?: string, 1?: string, 2?: string, 3?: string},
     *     2: string|null,
     *     3: ConnectionRefusal|null,
     *     4: bool,
     *     5: string,
     *     6: string
     * }>
     */
    public static function cases(): array
    {
        $key = self::KEY;
        $default = self::DEFAULT_ORIGIN;
        $other = self::OTHER_ORIGIN;

        return [
            'unknown provider' => ['gone', [$key], null, ConnectionRefusal::UnknownProvider, true, '', ''],
            'unknown provider, its endpoint setting still shown' => [
                'gone', ['', $other . '/v1'], null, ConnectionRefusal::UnknownProvider, false, '', $other,
            ],
            'invalid endpoint setting' => [
                'test_provider', [$key, 'http://llm.test.example'], null, ConnectionRefusal::InvalidEndpoint,
                true, '', '',
            ],
            'no endpoint setting and no default' => [
                'test_custom', [$key], null, ConnectionRefusal::NoEndpoint, true, '', '',
            ],
            'no model anywhere' => [
                'test_custom', [$key, $other], null, ConnectionRefusal::NoModel, true, '', $other,
            ],
            'a model setting that is not a model name' => [
                'test_provider', [$key, '', 'bad model'], null, ConnectionRefusal::InvalidModel, true, '', $default,
            ],
            'a model override that is not a model name' => [
                'test_provider', [$key], '<model>', ConnectionRefusal::InvalidModel, true, '', $default,
            ],
            'no credential' => ['test_provider', [], null, ConnectionRefusal::NoCredential, false, '', $default],
            'bound and equal' => ['test_provider', [$key, '', '', $default], null, null, true, $default, $default],
            'bound and equal on another endpoint the key was saved for' => [
                'test_provider', [$key, $other . '/v1', '', $other], null, null, true, $other, $other,
            ],
            'bound and different' => [
                'test_provider', [$key, $other, '', $default], null, ConnectionRefusal::OriginMismatch,
                true, $default, $other,
            ],
            'bound elsewhere, endpoint left on the default' => [
                'test_provider', [$key, '', '', $other], null, ConnectionRefusal::OriginMismatch,
                true, $other, $default,
            ],
            'unbound with the default endpoint' => ['test_provider', [$key], null, null, true, '', $default],
            'unbound with an endpoint setting on another origin' => [
                'test_provider', [$key, $other], null, ConnectionRefusal::UnboundCredential, true, '', $other,
            ],
            'unbound with an endpoint setting equal to the default' => [
                'test_provider', [$key, $default . '/'], null, null, true, '', $default,
            ],
            'unbound with a path prefix on the default origin' => [
                'test_provider', [$key, $default . ':443/v2'], null, null, true, '', $default,
            ],
            'unbound, and the provider declares no default' => [
                'test_custom', [$key, $other, 'set-model'], null, ConnectionRefusal::UnboundCredential,
                true, '', $other,
            ],
            'no credential required, none stored' => [
                'test_open', [], null, null, false, '', 'http://localhost:11434',
            ],
            'no credential required: both origin rules ignored' => [
                'test_open', [$key, $other, '', $default . ':8443'], null, null, true, $default . ':8443', $other,
            ],
        ];
    }

    /**
     * The resolver over three test providers: one with a default endpoint and model, one with neither, and one
     * that requires no credential
     *
     * @param ConnectionFactoryInterface|null $connectionFactory
     * @return ConnectionResolver
     */
    private function resolver(?ConnectionFactoryInterface $connectionFactory = null): ConnectionResolver
    {
        $providers = new ProviderRegistry(new ProviderFactory(), [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => self::DEFAULT_ORIGIN,
                'default_model' => 'test-model',
            ],
            'test_custom' => [
                'label' => 'Test custom endpoint',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'requires_endpoint' => true,
            ],
            'test_open' => [
                'label' => 'Test open provider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => 'http://localhost:11434',
                'default_model' => 'local-model',
                'requires_credential' => false,
            ],
        ]);

        return new ConnectionResolver(
            $providers,
            $this->settings,
            new EndpointRules(),
            $connectionFactory ?? new ConnectionFactory(),
            new ProviderStatusFactory(),
            $this->limits,
            new ProviderHealth($this->health, new Clock(), new UtcCalendar(), new MomentFactory()),
            new EffectiveModel($this->settings)
        );
    }

    /**
     * @param string $model
     */
    #[DataProvider('modelsHoldingTheKey')]
    public function testAModelThatHoldsTheKeyLeavesTheProviderUnusable(string $model): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY, '', $model);

        $status = $resolver->status('test_provider');

        self::assertSame(ConnectionRefusal::ModelHoldsCredential, $status->getRefusal());
        self::assertFalse($status->isUsable());
        self::assertTrue($status->isCredentialSet());
        self::assertNull($resolver->connection('test_provider'));
        self::assertSame(
            ConnectionRefusal::ModelHoldsCredential,
            (new ProviderStatus($resolver))->of('test_provider')->getRefusal(),
            'The published status reports the same refusal.'
        );
        $this->assertNoCredentialIn($status);
    }

    public function testAFeaturesModelThatHoldsTheKeyIsRefusedToo(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY);

        self::assertSame(
            ConnectionRefusal::ModelHoldsCredential,
            $resolver->status('test_provider', self::KEY)->getRefusal()
        );
        self::assertNull($resolver->connection('test_provider', 'feature-' . self::KEY));
        self::assertNotNull($resolver->connection('test_provider', 'feature-model'));
    }

    public function testAnEmptyKeyNeverMakesAModelHoldIt(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', '', '', 'sk-model-like-name');
        $this->settings->set('test_open', 'sk-test-credential-5f3a', '', 'local-sk-test-credential-5f3a');

        self::assertSame(ConnectionRefusal::NoCredential, $resolver->status('test_provider')->getRefusal());
        self::assertTrue(
            $resolver->status('test_open')->isUsable(),
            'A provider that takes no credential carries none, so its model holds none.'
        );
    }

    public function testATypedKeyInsideTheStoredModelRefusesTheTest(): void
    {
        $resolver = $this->resolver();
        $this->settings->set('test_provider', self::KEY, '', 'model-sk-typed-credential-91c4');

        self::assertSame(
            ConnectionRefusal::ModelHoldsCredential,
            $resolver->candidateStatus('test_provider', '', 'sk-typed-credential-91c4')->getRefusal()
        );
        self::assertNull($resolver->candidateConnection('test_provider', '', 'sk-typed-credential-91c4'));
        self::assertTrue(
            $resolver->candidateStatus('test_provider', '')->isUsable(),
            'The stored key is not in that model.'
        );
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function modelsHoldingTheKey(): array
    {
        return [
            'the model is the key' => [self::KEY],
            'the key inside a longer model name' => ['model-' . self::KEY . '-2026'],
        ];
    }

    /**
     * The model of the test provider's connection
     *
     * @param ConnectionResolver $resolver
     * @param string|null $modelOverride
     * @return string
     */
    private function modelOf(ConnectionResolver $resolver, ?string $modelOverride): string
    {
        $connection = $resolver->connection('test_provider', $modelOverride);
        self::assertNotNull($connection);

        return $connection->getModel();
    }

    /**
     * Every string argument of every frame of an exception's trace, arrays opened
     *
     * @param \Throwable $exception
     * @return list<string>
     */
    private function argumentsOf(\Throwable $exception): array
    {
        $strings = [];
        $collect = static function (mixed $value) use (&$collect, &$strings): void {
            if (is_string($value)) {
                $strings[] = $value;
            }
            if (is_array($value)) {
                array_walk($value, $collect);
            }
        };
        foreach ($exception->getTrace() as $frame) {
            $collect($frame['args'] ?? []);
        }

        return $strings;
    }

    /**
     * Neither printing nor encoding a status shows the credential
     *
     * @param object $status
     * @return void
     */
    private function assertNoCredentialIn(object $status): void
    {
        ob_start();
        var_dump($status);
        $dumped = (string) ob_get_clean();

        self::assertStringNotContainsString(self::KEY, $dumped);
        self::assertStringNotContainsString(self::KEY, print_r($status, true));
        self::assertStringNotContainsString(self::KEY, var_export($status, true));
        self::assertStringNotContainsString(self::KEY, (string) json_encode($status));
    }
}
