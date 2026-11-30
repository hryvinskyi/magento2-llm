<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Api\FeatureSampleInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSaver;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSlice;
use Hryvinskyi\Llm\Test\Unit\Fake\FeaturePresentationFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingRepository;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;

/**
 * The features the wizard's features tests run against: the real registry, presentations and setting rules over
 * settings held in memory.
 *
 * Features: `test_suggest` (writing, pressed as a button, fully presented, 350 tokens in and 60 out, its own sample)
 * and `test_digest` (writing, run on a schedule, presented by the fallback, no daily limit by default). Providers:
 * `test_hosted` and `test_other`, both writing.
 */
trait BuildsTheFeatures
{
    /**
     * The settings in the store
     *
     * @var FeatureSettingRepository
     */
    private FeatureSettingRepository $featureSettings;

    /**
     * The registered features
     *
     * @return FeatureRegistry
     */
    private static function testFeatures(): FeatureRegistry
    {
        $sample = new class implements FeatureSampleInterface {
            public function sampleInput(): string
            {
                return '{"name": "<b>_test</b>"}';
            }
        };

        return new FeatureRegistry([
            'test_suggest' => new Feature(
                'test_suggest',
                'Suggest a text',
                'writing',
                'Test_Module',
                'The name of a test item.',
                moduleLabel: 'Test Module',
                icon: 'edit_note',
                description: 'Writes a test text.',
                places: ['Test page'],
                typicalInputTokens: 350,
                typicalOutputTokens: 60,
                resultNote: 'Shown in the form.',
                sample: $sample
            ),
            'test_digest' => new Feature(
                'test_digest',
                'Write a digest',
                'writing',
                'Test_Module',
                'The day\'s test items.',
                defaultDailyLimit: 0,
                trigger: 'background'
            ),
        ]);
    }

    /**
     * The providers settings may pin a feature to
     *
     * @return ProviderRegistry
     */
    private static function featureProviders(): ProviderRegistry
    {
        $writer = static fn (string $label): array => [
            'label' => $label,
            'protocol' => 'test_protocol',
            'abilities' => ['writing'],
            'default_endpoint' => 'https://hosted.test.example',
        ];

        return new ProviderRegistry(new ProviderFactory(), [
            'test_hosted' => $writer('Test Hosted'),
            'test_other' => $writer('Test Other'),
        ]);
    }

    /**
     * An empty store of feature settings
     *
     * @return void
     */
    private function storeNoFeatureSettings(): void
    {
        $this->featureSettings = new FeatureSettingRepository(
            self::testFeatures(),
            new FeatureSettingRules(self::testFeatures(), new ProviderEligibility(self::featureProviders()))
        );
    }

    /**
     * The features' slice over the store
     *
     * @return FeaturesSlice
     */
    private function featuresSlice(): FeaturesSlice
    {
        $features = self::testFeatures();

        return new FeaturesSlice(
            $features,
            new FeaturePresentations($features, new FeaturePresentationFactory(), new Logger()),
            $this->featureSettings,
            self::featureProviders()
        );
    }

    /**
     * The features' saver over the store
     *
     * @return FeaturesSaver
     */
    private function featuresSaver(): FeaturesSaver
    {
        return new FeaturesSaver(self::testFeatures(), $this->featureSettings, new FeatureSettingFactory());
    }
}
