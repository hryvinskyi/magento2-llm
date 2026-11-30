<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureSettingRefusal;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a feature setting must satisfy to be saved, and in which order it is checked
 */
class FeatureSettingRulesTest extends TestCase
{
    use DeclaresTestProviders;

    #[DataProvider('savable')]
    public function testASettingWithinTheRulesIsSavable(FeatureSetting $setting): void
    {
        $this->rules()->assertSavable($setting);

        $this->addToAssertionCount(1);
    }

    #[DataProvider('refused')]
    public function testASettingOutsideTheRulesIsRefusedForTheFirstRuleItBreaks(
        FeatureSettingRefusal $reason,
        FeatureSetting $setting
    ): void {
        try {
            $this->rules()->assertSavable($setting);
            self::fail(sprintf('Expected the refusal "%s".', $reason->value));
        } catch (InvalidFeatureSettingException $exception) {
            self::assertSame($reason, $exception->getReason(), $exception->getMessage());
            self::assertStringContainsString($setting->getFeatureKey(), $exception->getMessage());
        }
    }

    /**
     * @return array<string, array{0: FeatureSetting}>
     */
    public static function savable(): array
    {
        return [
            'off, nothing overridden' => [new FeatureSetting('test_write', false)],
            'on, a provider with the ability' => [new FeatureSetting('test_write', true, 'test_writer')],
            'a provider with both abilities' => [new FeatureSetting('test_decide', true, 'test_both')],
            'a decision by estimate' => [new FeatureSetting('test_decide', true, 'test_writer')],
            'a model with its provider' => [
                new FeatureSetting('test_write', true, 'test_writer', 'org/model-1.5:fast'),
            ],
            'a model of 128 characters' => [
                new FeatureSetting('test_write', true, 'test_writer', str_repeat('m', 128)),
            ],
            'no limit' => [new FeatureSetting('test_write', true, null, null, 0)],
            'the highest limit' => [new FeatureSetting('test_write', true, null, null, 1000000)],
        ];
    }

    /**
     * @return array<string, array{0: FeatureSettingRefusal, 1: FeatureSetting}>
     */
    public static function refused(): array
    {
        return [
            'an unregistered feature' => [
                FeatureSettingRefusal::UnknownFeature,
                new FeatureSetting('nobody_registers_this', true),
            ],
            'an unregistered feature comes first' => [
                FeatureSettingRefusal::UnknownFeature,
                new FeatureSetting('nobody_registers_this', true, 'gone', 'bad model', -1),
            ],
            'an undeclared provider' => [
                FeatureSettingRefusal::Provider,
                new FeatureSetting('test_write', true, 'gone'),
            ],
            'an empty provider code' => [FeatureSettingRefusal::Provider, new FeatureSetting('test_write', true, '')],
            'a provider without the ability' => [
                FeatureSettingRefusal::Provider,
                new FeatureSetting('test_write', true, 'test_decider'),
            ],
            'the provider comes before the model' => [
                FeatureSettingRefusal::Provider,
                new FeatureSetting('test_write', true, 'test_decider', 'bad model', -1),
            ],
            'a model with a space' => [
                FeatureSettingRefusal::Model,
                new FeatureSetting('test_write', true, 'test_writer', 'bad model'),
            ],
            'an empty model' => [
                FeatureSettingRefusal::Model,
                new FeatureSetting('test_write', true, 'test_writer', ''),
            ],
            'a model of 129 characters' => [
                FeatureSettingRefusal::Model,
                new FeatureSetting('test_write', true, 'test_writer', str_repeat('m', 129)),
            ],
            'the model grammar comes before the missing provider' => [
                FeatureSettingRefusal::Model,
                new FeatureSetting('test_write', true, null, '<model>'),
            ],
            'a model without a provider' => [
                FeatureSettingRefusal::ModelWithoutProvider,
                new FeatureSetting('test_write', true, null, 'model-1', -1),
            ],
            'a negative limit' => [
                FeatureSettingRefusal::DailyLimit,
                new FeatureSetting('test_write', true, null, null, -1),
            ],
            'a limit over a million' => [
                FeatureSettingRefusal::DailyLimit,
                new FeatureSetting('test_write', true, null, null, 1000001),
            ],
        ];
    }

    private function rules(): FeatureSettingRules
    {
        return new FeatureSettingRules(self::testFeatures(), new ProviderEligibility(self::testProviders()));
    }
}
