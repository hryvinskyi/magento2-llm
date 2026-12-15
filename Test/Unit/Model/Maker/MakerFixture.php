<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Data\ResolvedSettings;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Feature\FeatureStateOutcomes;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Model\Maker\CallFlow;
use Hryvinskyi\Llm\Model\Maker\CallTexts;
use Hryvinskyi\Llm\Model\Maker\DecisionCall;
use Hryvinskyi\Llm\Model\Maker\DecisionMaker;
use Hryvinskyi\Llm\Model\Maker\DecisionPrompt;
use Hryvinskyi\Llm\Model\Maker\FailureLog;
use Hryvinskyi\Llm\Model\Maker\ReasonGrammar;
use Hryvinskyi\Llm\Model\Maker\TextWriter;
use Hryvinskyi\Llm\Model\Maker\WritingCall;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Schema\SchemaRules;
use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Hryvinskyi\Llm\Model\Transport\Redactor;
use Hryvinskyi\Llm\Test\Unit\Fake\Budget;
use Hryvinskyi\Llm\Test\Unit\Fake\CallActor;
use Hryvinskyi\Llm\Test\Unit\Fake\CallArea;
use Hryvinskyi\Llm\Test\Unit\Fake\CallContextFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionProtocol;
use Hryvinskyi\Llm\Test\Unit\Fake\DecisionResultFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\GeneratedDecisionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\Money;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\RecordingListener;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingProtocol;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingResultFactory;

/**
 * The two makers over fakes of every port they use: the area, the feature `test_feature`, its settings with a
 * connection to `test_provider` (protocol `test_protocol`, credential CREDENTIAL, model `test-model`), the
 * daily limit, the money step (nothing priced and no budget unless the test sets them), the limits of a call (as
 * high as a request allows unless the test lowers them), a scripted decision and writing adapter, the listener pool
 * with a recording listener, the clock, the log and who is calling (nobody named unless the test says so).
 *
 * Which adapters the protocol pool holds is the test's choice, made when a maker is built.
 */
class MakerFixture
{
    public const CREDENTIAL = 'sk-test-credential-7c41';
    public const DAILY_LIMIT = 40;

    /**
     * @var CallArea
     */
    public CallArea $area;
    /**
     * @var FeatureSettings
     */
    public FeatureSettings $settings;
    /**
     * @var Budget
     */
    public Budget $budget;
    /**
     * @var Clock
     */
    public Clock $clock;
    /**
     * @var Logger
     */
    public Logger $logger;
    /**
     * @var RecordingListener
     */
    public RecordingListener $listener;
    /**
     * @var DecisionProtocol
     */
    public DecisionProtocol $decisionProtocol;
    /**
     * @var WritingProtocol
     */
    public WritingProtocol $writingProtocol;
    /**
     * @var GeneratedDecisionFactory
     */
    public GeneratedDecisionFactory $generatedDecisions;
    /**
     * @var Thresholds
     */
    public Thresholds $thresholds;
    /**
     * @var ConnectionInterface
     */
    public ConnectionInterface $connection;
    /**
     * @var CallLimits
     */
    public CallLimits $limits;
    /**
     * @var Money
     */
    public Money $money;
    /**
     * @var CallActor
     */
    public CallActor $actor;

    /**
     * @param string $featureAbility the ability `test_feature` is registered with
     */
    public function __construct(private readonly string $featureAbility)
    {
        $this->area = new CallArea();
        $this->thresholds = new Thresholds(0.8, 0.2);
        $this->connection = new Connection(
            (new ProviderFactory())->create(
                'test_provider',
                'Test provider',
                'test_protocol',
                [Ability::Decision, Ability::Writing],
                'https://llm.test.example',
                'test-model',
                true,
                false
            ),
            'https://llm.test.example',
            'test-model',
            self::CREDENTIAL
        );
        $this->settings = new FeatureSettings(
            new ResolvedSettings(true, $this->thresholds, self::DAILY_LIMIT, $this->connection)
        );
        $this->budget = new Budget();
        $this->clock = new Clock(1767225600, 5000, 250);
        $this->logger = new Logger();
        $this->listener = new RecordingListener();
        $this->decisionProtocol = new DecisionProtocol();
        $this->writingProtocol = new WritingProtocol();
        $this->limits = new CallLimits();
        $this->generatedDecisions = new GeneratedDecisionFactory($this->limits);
        $this->money = new Money($this->clock, $this->limits);
        $this->actor = new CallActor();
    }

    /**
     * Settings of a feature that is on, with or without a connection
     *
     * @param bool $enabled
     * @param bool $withConnection
     * @return void
     */
    public function setSettings(bool $enabled, bool $withConnection): void
    {
        $this->settings->settings = new ResolvedSettings(
            $enabled,
            $this->thresholds,
            self::DAILY_LIMIT,
            $withConnection ? $this->connection : null
        );
    }

    /**
     * The decision maker over a pool that holds the adapters asked for
     *
     * @param bool $withDecision
     * @param bool $withWriting
     * @return DecisionMaker
     */
    public function decisionMaker(bool $withDecision = true, bool $withWriting = true): DecisionMaker
    {
        return new DecisionMaker(
            $this->flow(),
            new DecisionCall(
                $this->pool($withDecision, $withWriting),
                $this->generatedDecisions,
                new DecisionResultFactory(),
                new ThresholdsFactory(),
                new CallRecordFactory(),
                new CallTexts(new DecisionPrompt()),
                new DecisionPrompt(),
                $this->limits
            )
        );
    }

    /**
     * The text writer over a pool that holds the adapters asked for
     *
     * @param bool $withDecision
     * @param bool $withWriting
     * @return TextWriter
     */
    public function textWriter(bool $withDecision = true, bool $withWriting = true): TextWriter
    {
        return new TextWriter(
            $this->flow(),
            new WritingCall(
                $this->pool($withDecision, $withWriting),
                new WritingResultFactory(),
                new SchemaRules(),
                new CallRecordFactory(),
                new CallTexts(new DecisionPrompt()),
                $this->limits,
                new WritingRequestFactory()
            )
        );
    }

    /**
     * Every log line, as one text
     *
     * @return string
     */
    public function log(): string
    {
        return implode("\n", $this->logger->lines);
    }

    /**
     * The flow shared by the makers
     *
     * @return CallFlow
     */
    public function flow(): CallFlow
    {
        $providers = new ProviderRegistry(new ProviderFactory(), [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision', 'writing'],
                'default_endpoint' => 'https://llm.test.example',
                'default_model' => 'test-model',
            ],
        ]);

        return new CallFlow(
            $this->area,
            new FeatureRegistry([
                'test_feature' => new Feature(
                    'test_feature',
                    'Test feature',
                    $this->featureAbility,
                    'Test_Module',
                    'A test text leaves the store.'
                ),
            ]),
            $this->settings,
            $this->budget,
            new CallListeners($this->logger, ['recording' => $this->listener]),
            $this->clock,
            new FailureLog(
                $this->logger,
                new Redactor(),
                new StoredCredentials($providers, (new ProviderSettings())->set('test_provider', self::CREDENTIAL))
            ),
            new ReasonGrammar(),
            $this->money->spending(),
            $this->actor,
            new CallContextFactory(),
            new FeatureStateOutcomes()
        );
    }

    /**
     * The protocol pool with the adapters asked for under `test_protocol`
     *
     * @param bool $withDecision
     * @param bool $withWriting
     * @return ProtocolPool
     */
    private function pool(bool $withDecision, bool $withWriting): ProtocolPool
    {
        return new ProtocolPool(
            $withDecision ? ['test_protocol' => $this->decisionProtocol] : [],
            $withWriting ? ['test_protocol' => $this->writingProtocol] : []
        );
    }
}
