<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\CallContextFactoryInterface;
use Hryvinskyi\Llm\Api\ConversationInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ConversationRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\FeatureSettingRefusal;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolPoolInterface;
use Hryvinskyi\Llm\Api\Protocol\FeatureSettingsInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Call\CallActorInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Maker\Conversation;
use Hryvinskyi\Llm\Model\Maker\ConversationCall;
use Hryvinskyi\Llm\Model\Money\MonthlyBudgetInterface;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Protocol\ConversationProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\ResourceModel\Call;
use Hryvinskyi\Llm\Model\Settings\ModuleSettingsInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

// The tests use the real service, store configuration, budget, health and journal over a recording adapter.
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class ConversationTest extends TestCase
{
    use DeclaresTestProviders;

    private const FEATURE = 'test_conversation';
    private const CREDENTIAL = 'sk-test-"conversation\\71c2';
    private const ORIGIN = 'https://conversation.test.example';
    private const REQUEST_CONTEXT = 'request-context-secret';

    /**
     * @var RecordingConversationProtocol
     */
    private RecordingConversationProtocol $protocol;

    protected function setUp(): void
    {
        $this->forgetConversationServices();
        $this->forgetHoldersOfRegistries();
        $objectManager = $this->testObjectManager();
        $providers = $this->newInstance(ProviderRegistry::class, ['providers' => [
            'test_chat' => [
                'label' => 'Chat',
                'protocol' => 'test_protocol',
                'abilities' => ['conversation'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'chat-model',
                'models' => ['chat-model' => ['price_in' => '100', 'price_out' => '400']],
                'prices_as_of' => '2026-11-14',
            ],
            'test_override' => [
                'label' => 'Override',
                'protocol' => 'test_protocol',
                'abilities' => ['conversation', 'writing'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'override-model',
                'requires_credential' => false,
            ],
            'test_write_only' => [
                'label' => 'Writer',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'writing-model',
            ],
            'test_decide_only' => [
                'label' => 'Decider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => self::ORIGIN,
                'default_model' => 'decision-model',
            ],
        ]]);
        $features = $this->newInstance(FeatureRegistry::class, ['features' => [
            self::FEATURE => $this->newInstance(Feature::class, [
                'key' => self::FEATURE,
                'label' => 'Test conversation',
                'ability' => 'conversation',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test transcript leaves the store.',
            ]),
        ]]);
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($features, FeatureRegistryInterface::class, true);
        $this->protocol = $this->newInstance(RecordingConversationProtocol::class);
        $pool = $this->newInstance(ConversationProtocolPool::class, [
            'conversationProtocols' => ['test_protocol' => $this->protocol],
        ]);
        $objectManager->addSharedInstance($pool, ConversationProtocolPoolInterface::class, true);
    }

    protected function tearDown(): void
    {
        $this->forgetConversationServices();
        $this->forgetTestProviders();
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/conversation/provider', 'test_chat'),
        Config('hryvinskyi_llm/provider_test_chat/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_chat/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/limits/max_output_tokens', '40'),
        Config('hryvinskyi_llm/limits/monthly_budget', '5'),
        Config('hryvinskyi_llm/journal/keep_texts', 1),
    ]
    public function testTheConversationSettlesRealSpendAndTheDailyRefusalReleasesItsReservation(): void
    {
        $this->enableFeature(null, 1);
        $monthly = $this->service(MonthlyBudgetInterface::class);
        $spentBefore = $monthly->spentThisMonth();

        $answered = $this->converse();
        $refused = $this->converse();

        self::assertSame(Outcome::Answered, $answered->getOutcome());
        self::assertSame('test_chat', $answered->getProvider());
        self::assertSame(Outcome::OverBudget, $refused->getOutcome());
        self::assertSame(CoreReasonInterface::DAILY_LIMIT, $refused->getReason());
        self::assertSame([40], $this->protocol->outputCaps);
        self::assertSame(1, $this->service(BudgetInterface::class)->usedToday(self::FEATURE));
        self::assertSame($spentBefore + 3000000, $monthly->spentThisMonth());
        self::assertSame(0, $monthly->reservedThisMonth());
        $line = $this->onlyLine();
        self::assertSame('conversation', $line[Call::ABILITY]);
        self::assertSame(CallActorInterface::CLI, $line[Call::ACTOR]);
        self::assertSame('Draft subject', $line[Call::SUBJECT]);
        self::assertSame('3000000', self::scalar($line[Call::COST_NANO]));
        self::assertIsString($line[Call::REQUEST_TEXT]);
        self::assertIsString($line[Call::ANSWER_TEXT]);
        self::assertSame([
            'system' => 'Continue the draft.',
            'messages' => [
                ['role' => 'user', 'content' => 'Find the draft. [redacted]'],
                ['role' => 'assistant', 'content' => 'Draft found.', 'tool_calls' => []],
                ['role' => 'user', 'content' => 'Continue.'],
            ],
            'tools' => [],
        ], json_decode($line[Call::REQUEST_TEXT], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame([
            'content' => 'Draft ready. [redacted]',
            'tool_calls' => [],
            'stop_reason' => 'end_turn',
        ], json_decode($line[Call::ANSWER_TEXT], true, flags: JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString(self::REQUEST_CONTEXT, $line[Call::REQUEST_TEXT]);
        self::assertStringNotContainsString(RecordingConversationProtocol::SECRET, $line[Call::ANSWER_TEXT]);
        self::assertStringNotContainsString(self::CREDENTIAL, $line[Call::REQUEST_TEXT] . $line[Call::ANSWER_TEXT]);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/conversation/provider', 'test_chat'),
        Config('hryvinskyi_llm/provider_test_chat/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_chat/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/limits/max_output_tokens', '40'),
        Config('hryvinskyi_llm/limits/monthly_budget', '0.01'),
    ]
    public function testTheMonthlyRefusalKeepsTheDailyAllowanceAndSendsNothing(): void
    {
        $this->enableFeature();

        $refused = $this->converse();

        self::assertSame(Outcome::OverBudget, $refused->getOutcome());
        self::assertSame(CoreReasonInterface::MONTHLY_BUDGET, $refused->getReason());
        self::assertSame([], $this->protocol->outputCaps);
        self::assertSame(0, $this->service(BudgetInterface::class)->usedToday(self::FEATURE));
        self::assertSame([], $this->lines());
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/conversation/provider', 'test_chat'),
        Config('hryvinskyi_llm/provider_test_chat/credential', self::CREDENTIAL),
        Config('hryvinskyi_llm/provider_test_chat/credential_origin', self::ORIGIN),
        Config('hryvinskyi_llm/limits/max_output_tokens', '40'),
        Config('hryvinskyi_llm/journal/keep_texts', 0),
    ]
    public function testARefusedCredentialPausesTheKeyAndTheJournalKeepsUsageWithoutTexts(): void
    {
        $this->enableFeature();
        $answered = $this->converse(18);
        $this->protocol->refuseCredential = true;

        $refused = $this->converse();
        $paused = $this->converse();

        self::assertSame(Outcome::Answered, $answered->getOutcome());
        self::assertSame(Outcome::Failed, $refused->getOutcome());
        self::assertSame(ProtocolReasonInterface::UNAUTHORIZED, $refused->getReason());
        self::assertSame(3, $refused->getUsage()->getInputTokens());
        self::assertSame(Outcome::NotConfigured, $paused->getOutcome());
        self::assertSame(CoreReasonInterface::CREDENTIAL_REFUSED, $paused->getReason());
        self::assertSame([18, 40], $this->protocol->outputCaps);
        $lines = $this->lines();
        self::assertCount(2, $lines);
        self::assertSame('3', self::scalar($lines[1][Call::INPUT_TOKENS]));
        self::assertNull($lines[0][Call::REQUEST_TEXT]);
        self::assertNull($lines[0][Call::ANSWER_TEXT]);
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/decision/provider', 'test_decide_only'),
        Config('hryvinskyi_llm/writing/provider', 'test_write_only'),
        Config('hryvinskyi_llm/conversation/provider', 'test_chat'),
    ]
    public function testTheAdminSelectorAndFeatureSettingsUseConversationEligibility(): void
    {
        $field = $this->service(Structure::class)->getElement('hryvinskyi_llm/conversation/provider');
        self::assertInstanceOf(Field::class, $field);
        $options = array_column($field->getOptions(), 'value');
        sort($options);
        self::assertSame(['', 'test_chat', 'test_override'], $options);

        $defaults = $this->service(ModuleSettingsInterface::class);
        self::assertSame('test_decide_only', $defaults->defaultProvider(Ability::Decision));
        self::assertSame('test_write_only', $defaults->defaultProvider(Ability::Writing));
        $this->enableFeature('test_override');
        $settings = $this->service(FeatureSettingsInterface::class);
        self::assertSame(
            'test_override',
            $settings->forFeature(self::FEATURE)->getConnection()?->getProvider()->getCode()
        );

        $this->enableFeature();
        $config = $this->service(MutableScopeConfigInterface::class);
        foreach (['test_write_only', 'test_decide_only'] as $ineligible) {
            $config->setValue('hryvinskyi_llm/conversation/provider', $ineligible);
            self::assertNull($settings->forFeature(self::FEATURE)->getConnection());
            try {
                $this->enableFeature($ineligible);
                self::fail('An ineligible provider was saved as a conversation override.');
            } catch (InvalidFeatureSettingException $exception) {
                self::assertSame(FeatureSettingRefusal::Provider, $exception->getReason());
            }
        }
    }

    /**
     * @param string|null $provider
     * @param int|null $dailyLimit
     * @return void
     */
    private function enableFeature(?string $provider = null, ?int $dailyLimit = null): void
    {
        $factory = $this->service(FeatureSettingFactoryInterface::class);
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $factory->create(self::FEATURE, true, $provider, null, $dailyLimit)
        );
    }

    /**
     * @param int $cap
     * @return ConversationResultInterface
     */
    private function converse(int $cap = 100): ConversationResultInterface
    {
        return $this->service(ConversationInterface::class)->converse(
            self::FEATURE,
            $this->service(ConversationRequestFactoryInterface::class)->create(
                'Continue the draft.',
                [
                    ['role' => 'user', 'content' => 'Find the draft. ' . self::CREDENTIAL],
                    [
                        'role' => 'assistant',
                        'content' => 'Draft found.',
                        'tool_calls' => [],
                        'continuation' => ['provider' => 'test_chat', 'data' => ['signature' => self::REQUEST_CONTEXT]],
                    ],
                    ['role' => 'user', 'content' => 'Continue.'],
                ],
                [],
                $cap
            ),
            $this->service(CallContextFactoryInterface::class)->create('Draft subject')
        );
    }

    /**
     * @return array<mixed>
     */
    private function onlyLine(): array
    {
        $lines = $this->lines();
        self::assertCount(1, $lines);

        return $lines[0];
    }

    /**
     * @return list<array<mixed>>
     */
    private function lines(): array
    {
        $resource = $this->service(Call::class);
        $connection = $resource->getConnection();
        self::assertInstanceOf(AdapterInterface::class, $connection);
        $rows = [];
        $select = $connection->select()->from($resource->getMainTable())->where(
            Call::FEATURE_KEY . ' = ?',
            self::FEATURE
        )->order(Call::CALL_ID);
        foreach ($connection->fetchAll($select) as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param mixed $value
     * @return string
     */
    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return void
     */
    private function forgetConversationServices(): void
    {
        $objectManager = $this->testObjectManager();
        $objectManager->removeSharedInstance(ConversationProtocolPoolInterface::class, true);
        foreach ([Conversation::class, ConversationCall::class, ModelPrices::class] as $service) {
            $objectManager->removeSharedInstance($service);
        }
    }
}
