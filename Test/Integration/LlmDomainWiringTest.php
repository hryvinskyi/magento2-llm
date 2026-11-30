<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\AnswerFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderFactoryInterface;
use Hryvinskyi\Llm\Api\Data\QuestionFactoryInterface;
use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\Llm\Api\Data\ThresholdsFactoryInterface;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultFactoryInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsFactoryInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\SchemaRulesInterface;
use Hryvinskyi\Llm\Model\Data\Factory\AnswerFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ConnectionFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\DecisionRequestFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\DecisionResultFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ProviderFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\QuestionFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ResolvedSettingsFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\ThresholdsFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\UsageFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\WritingRequestFactoryAdapter;
use Hryvinskyi\Llm\Model\Data\Factory\WritingResultFactoryAdapter;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Schema\SchemaRules;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every port of the module's domain resolves through the real container, the registries take what other modules
 * declare, and the resolved factories build real values
 */
class LlmDomainWiringTest extends TestCase
{
    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testEveryPortResolvesToItsImplementation(string $port, string $implementation): void
    {
        self::assertInstanceOf($implementation, $this->service($port));
    }

    public function testTheFeatureRegistryFindsAFeatureDeclaredThroughTheContainer(): void
    {
        $feature = Bootstrap::getObjectManager()->create(Feature::class, [
            'key' => 'sample_feature',
            'label' => 'Sample feature',
            'ability' => 'writing',
            'moduleName' => 'Acme_Sample',
            'disclosure' => 'A sample text leaves the store.',
        ]);
        $registry = Bootstrap::getObjectManager()->create(
            FeatureRegistryInterface::class,
            ['features' => ['sample_feature' => $feature]]
        );
        self::assertInstanceOf(FeatureRegistryInterface::class, $registry);

        $found = $registry->get('sample_feature');

        self::assertSame($feature, $found);
        self::assertSame(Ability::Writing, $found->getAbility());
        self::assertSame(200, $found->getDefaultDailyLimit());
    }

    public function testTheProviderRegistryBuildsAProviderDeclaredAsData(): void
    {
        $registry = Bootstrap::getObjectManager()->create(ProviderRegistryInterface::class, [
            'providers' => [
                'example_provider' => [
                    'label' => 'Example provider',
                    'protocol' => 'example_protocol',
                    'abilities' => ['writing' => 'writing'],
                    'default_endpoint' => 'https://api.example.com',
                    'default_model' => 'sample-model-1',
                ],
            ],
        ]);
        self::assertInstanceOf(ProviderRegistryInterface::class, $registry);

        $provider = $registry->get('example_provider');

        self::assertSame('example_protocol', $provider->getProtocol());
        self::assertSame([Ability::Writing], $provider->getAbilities());
        self::assertTrue($provider->requiresCredential());
        self::assertSame(['example_provider'], array_keys($registry->forDecisionByEstimate()));
    }

    public function testTheDecisionFactoriesBuildRealValues(): void
    {
        $questions = $this->service(QuestionFactoryInterface::class);
        $answers = $this->service(AnswerFactoryInterface::class);
        $thresholds = $this->service(ThresholdsFactoryInterface::class)->create(0.85, 0.15);
        $request = $this->service(DecisionRequestFactoryInterface::class)->create('A sample text.', [
            $questions->yesNo('is_sample', 'Is it a sample?'),
            $questions->choice('kind', 'Which kind?', ['first' => 'The first.', 'second' => 'The second.']),
        ]);
        $results = $this->service(DecisionResultFactoryInterface::class);

        $answered = $results->answered(
            $request,
            ['is_sample' => $answers->yesNo('is_sample', 0.9), 'kind' => $answers->choice('kind', ['first' => 0.9])],
            $thresholds,
            $this->service(UsageFactoryInterface::class)->create(12, 3),
            'example_provider',
            'sample-model-1',
            false
        );
        $unanswered = $results->unanswered(Outcome::NotConfigured, $thresholds);
        $billed = $results->unanswered(
            Outcome::Malformed,
            $thresholds,
            'example_provider',
            'sample-model-1',
            $this->service(UsageFactoryInterface::class)->create(30, 4)
        );
        $unreadable = $answers->unreadable('is_sample');

        self::assertSame(QuestionKind::Choice, $request->getQuestions()[1]->getKind());
        self::assertSame(Verdict::Yes, $answered->answer('is_sample')?->verdict($thresholds));
        self::assertSame('first', $answered->answer('kind')?->chosen($thresholds));
        self::assertSame(12, $answered->getUsage()->getInputTokens());
        self::assertSame([], $unanswered->getAnswers());
        self::assertSame(0, $unanswered->getUsage()->getInputTokens() + $unanswered->getUsage()->getOutputTokens());
        self::assertSame(0, $unanswered->getUsage()->getRequests());
        self::assertSame(30, $billed->getUsage()->getInputTokens());
        self::assertSame(1, $billed->getUsage()->getRequests());
        self::assertSame([], $billed->getAnswers());
        self::assertFalse($unreadable->isReadable());
    }

    public function testTheWritingFactoriesBuildRealValues(): void
    {
        $requests = $this->service(WritingRequestFactoryInterface::class);
        $results = $this->service(WritingResultFactoryInterface::class);
        $schema = ['type' => 'object', 'properties' => ['summary' => ['type' => 'string']], 'required' => ['summary']];

        $free = $requests->create('Describe it.', 'An input.');
        $bound = $requests->create('Summarise it.', 'An input.', $schema, 300);
        $answered = $results->answered('{"summary":"Short."}', ['summary' => 'Short.'], $this->service(
            UsageFactoryInterface::class
        )->create(5, 2), 'example_provider', '');
        $unanswered = $results->unanswered(Outcome::Refused, 'example_provider', 'sample-model-1');
        $billed = $results->unanswered(
            Outcome::Refused,
            'example_provider',
            'sample-model-1',
            $this->service(UsageFactoryInterface::class)->create(8, 6)
        );

        self::assertNull($free->getSchema());
        self::assertSame(2000, $free->getMaxOutputTokens());
        self::assertSame($schema, $bound->getSchema());
        self::assertSame(['summary' => 'Short.'], $answered->getData());
        self::assertSame('', $unanswered->getText());
        self::assertNull($unanswered->getData());
        self::assertSame(0, $unanswered->getUsage()->getOutputTokens());
        self::assertSame(0, $unanswered->getUsage()->getRequests());
        self::assertSame(6, $billed->getUsage()->getOutputTokens());
        self::assertSame('', $billed->getText());
    }

    public function testTheWritingRequestChecksItsSchemaWithTheSchemaRulesOfTheContainer(): void
    {
        $this->expectException(InvalidRequestException::class);

        $this->service(WritingRequestFactoryInterface::class)->create('Do it.', '', ['type' => 'string']);
    }

    public function testTheProtocolSideFactoriesBuildRealValues(): void
    {
        $provider = $this->service(ProviderFactoryInterface::class)->create(
            'example_provider',
            'Example provider',
            'example_protocol',
            [Ability::Decision],
            'https://api.example.com',
            '',
            true,
            false
        );
        $thresholds = $this->service(ThresholdsFactoryInterface::class)->create(0.85, 0.15);
        $connection = $this->service(ConnectionFactoryInterface::class)->create(
            $provider,
            'https://api.example.com',
            'sample-model-1',
            'sample-credential'
        );
        $settings = $this->service(ResolvedSettingsFactoryInterface::class);

        $enabled = $settings->enabled($connection, $thresholds, 200);
        $withoutConnection = $settings->withoutConnection(true, $thresholds, 0);

        self::assertSame('sample-credential', $connection->getCredential());
        self::assertSame($connection, $enabled->getConnection());
        self::assertNull($withoutConnection->getConnection());
        self::assertTrue($withoutConnection->isEnabled());
    }

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function ports(): array
    {
        return [
            'schema rules' => [SchemaRulesInterface::class, SchemaRules::class],
            'feature registry' => [FeatureRegistryInterface::class, FeatureRegistry::class],
            'provider registry' => [ProviderRegistryInterface::class, ProviderRegistry::class],
            'protocol pool' => [ProtocolPoolInterface::class, ProtocolPool::class],
            'questions' => [QuestionFactoryInterface::class, QuestionFactoryAdapter::class],
            'decision requests' => [DecisionRequestFactoryInterface::class, DecisionRequestFactoryAdapter::class],
            'writing requests' => [WritingRequestFactoryInterface::class, WritingRequestFactoryAdapter::class],
            'thresholds' => [ThresholdsFactoryInterface::class, ThresholdsFactoryAdapter::class],
            'usage' => [UsageFactoryInterface::class, UsageFactoryAdapter::class],
            'answers' => [AnswerFactoryInterface::class, AnswerFactoryAdapter::class],
            'decision results' => [DecisionResultFactoryInterface::class, DecisionResultFactoryAdapter::class],
            'writing results' => [WritingResultFactoryInterface::class, WritingResultFactoryAdapter::class],
            'providers' => [ProviderFactoryInterface::class, ProviderFactoryAdapter::class],
            'connections' => [ConnectionFactoryInterface::class, ConnectionFactoryAdapter::class],
            'resolved settings' => [ResolvedSettingsFactoryInterface::class, ResolvedSettingsFactoryAdapter::class],
        ];
    }

    /**
     * A shared service from the container, checked against the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @return T
     */
    private function service(string $type): object
    {
        $service = Bootstrap::getObjectManager()->get($type);
        if (!$service instanceof $type) {
            self::fail(sprintf('The container does not resolve %s.', $type));
        }

        return $service;
    }
}
