<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Config\Source\DecisionProviders;
use Hryvinskyi\Llm\Model\Config\Source\WritingProviders;
use Hryvinskyi\Llm\Model\Connection\ConnectionResolver;
use Hryvinskyi\Llm\Model\Connection\ConnectionTester;
use Hryvinskyi\Llm\Model\Connection\ProviderStatus;
use Hryvinskyi\Llm\Model\Connection\TestWording;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureAvailability;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRepository;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Feature\FeatureStateReader;
use Hryvinskyi\Llm\Model\Health\ProviderHealthView;
use Hryvinskyi\Llm\Model\Journal\CallJournal;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Model\Maker\CallFlow;
use Hryvinskyi\Llm\Model\Maker\DecisionCall;
use Hryvinskyi\Llm\Model\Maker\DecisionMaker;
use Hryvinskyi\Llm\Model\Maker\FailureLog;
use Hryvinskyi\Llm\Model\Maker\TextWriter;
use Hryvinskyi\Llm\Model\Maker\WritingCall;
use Hryvinskyi\Llm\Model\Money\CallSpending;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Model\Provider\ProviderPresentations;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Settings\FeatureSettings;
use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;

/**
 * Declares test providers and features in the real container, the way another module's `di.xml` would, and
 * takes them out again.
 *
 * The registries are built through the object manager with the declarations as arguments and planted as the
 * shared instances of their interfaces; every shared service that holds a registry is dropped before and after,
 * so none built with the test declarations outlives the test, and none built without them is used by it.
 *
 * Providers: `test_provider` (writing, `https://llm.test.example`, model `test-model`), `test_custom` (writing,
 * no default endpoint or model) and `test_decider` (decision only). Features: `test_write` (writing) and
 * `test_decide` (decision).
 */
trait DeclaresTestProviders
{
    /**
     * Shared services that hold a registry, directly or through another one
     *
     * @var list<class-string>
     */
    private static array $holdersOfRegistries = [
        ProviderEligibility::class,
        ConnectionResolver::class,
        ProviderStatus::class,
        ConnectionTester::class,
        TestWording::class,
        ProviderPresentations::class,
        ModelCatalogue::class,
        FeatureSettingRules::class,
        FeatureSettingRepository::class,
        FeatureSettings::class,
        FeatureAvailability::class,
        FeatureStateReader::class,
        ProviderHealthView::class,
        FeaturePresentations::class,
        DecisionProviders::class,
        WritingProviders::class,
        StoredCredentials::class,
        CallJournal::class,
        CallListeners::class,
        FailureLog::class,
        CallFlow::class,
        CallSpending::class,
        DecisionCall::class,
        WritingCall::class,
        DecisionMaker::class,
        TextWriter::class,
    ];

    /**
     * Plant the test registries
     *
     * @return void
     */
    private function declareTestProviders(): void
    {
        $objectManager = $this->testObjectManager();
        $providers = $objectManager->create(ProviderRegistry::class, ['providers' => [
            'test_provider' => [
                'label' => 'Test provider',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://llm.test.example',
                'default_model' => 'test-model',
            ],
            'test_custom' => [
                'label' => 'Test custom endpoint',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'requires_endpoint' => true,
            ],
            'test_decider' => [
                'label' => 'Test decider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => 'https://decider.test.example',
                'default_model' => 'decider-model',
            ],
        ]]);
        $features = $objectManager->create(FeatureRegistry::class, ['features' => [
            'test_write' => $objectManager->create(Feature::class, [
                'key' => 'test_write',
                'label' => 'Test write',
                'ability' => 'writing',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test text leaves the store.',
            ]),
            'test_decide' => $objectManager->create(Feature::class, [
                'key' => 'test_decide',
                'label' => 'Test decide',
                'ability' => 'decision',
                'moduleName' => 'Test_Module',
                'disclosure' => 'A test text leaves the store.',
            ]),
        ]]);
        $this->forgetHoldersOfRegistries();
        $objectManager->addSharedInstance($providers, ProviderRegistryInterface::class, true);
        $objectManager->addSharedInstance($features, FeatureRegistryInterface::class, true);
    }

    /**
     * Take the test registries out again
     *
     * @return void
     */
    private function forgetTestProviders(): void
    {
        $objectManager = $this->testObjectManager();
        $objectManager->removeSharedInstance(ProviderRegistryInterface::class, true);
        $objectManager->removeSharedInstance(FeatureRegistryInterface::class, true);
        $this->forgetHoldersOfRegistries();
    }

    /**
     * Drop every shared service that holds a registry
     *
     * @return void
     */
    private function forgetHoldersOfRegistries(): void
    {
        foreach (self::$holdersOfRegistries as $holder) {
            $this->testObjectManager()->removeSharedInstance($holder);
        }
    }

    /**
     * The test framework's object manager
     *
     * @return ObjectManager
     */
    private function testObjectManager(): ObjectManager
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager instanceof ObjectManager) {
            self::fail('The test framework object manager is not in place.');
        }

        return $objectManager;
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

    /**
     * A new instance from the container, checked against the type asked for
     *
     * @template T of object
     * @param class-string<T> $type
     * @param array<string, mixed> $arguments
     * @return T
     */
    private function newInstance(string $type, array $arguments = []): object
    {
        $instance = Bootstrap::getObjectManager()->create($type, $arguments);
        if (!$instance instanceof $type) {
            self::fail(sprintf('The container does not create %s.', $type));
        }

        return $instance;
    }
}
