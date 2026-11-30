<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Wizard\FeaturesItem;
use PHPUnit\Framework\TestCase;

/**
 * The features' slice carries every registered feature as its module presents it, with its disclosure and its
 * setting as stored — on or off, the tier, the daily limit that applies and the provider it is pinned to — and nothing
 * secret
 */
class FeaturesSliceTest extends TestCase
{
    use BuildsTheFeatures;

    protected function setUp(): void
    {
        $this->storeNoFeatureSettings();
    }

    public function testTheSliceIsTheOneTheBrowserCodeIsBuiltAgainst(): void
    {
        $this->featureSettings->plant(new FeatureSetting('test_suggest', true));

        self::assertSame(self::contractFeatures(), $this->featuresSlice()->build());
    }

    public function testAStoredTierAndLimitAreCarriedAsStored(): void
    {
        $this->featureSettings->plant(new FeatureSetting('test_suggest', true, null, null, 25, ModelTier::Stronger));

        self::assertSame(
            ['enabled' => true, 'tier' => 'stronger', 'dailyLimit' => 25, 'pinnedTo' => null],
            $this->featuresSlice()->build()['features'][0]['setting']
        );
    }

    public function testAFeaturePinnedToAProviderSaysWhichAndAGoneProviderByItsCode(): void
    {
        $this->featureSettings->plant(new FeatureSetting('test_suggest', true, 'test_other', 'other-model', 5));
        $this->featureSettings->plant(new FeatureSetting('test_digest', true, 'gone_provider', 'gone-model'));

        $features = $this->featuresSlice()->build()['features'];

        self::assertSame(['code' => 'test_other', 'label' => 'Test Other'], $features[0]['setting']['pinnedTo']);
        self::assertSame(['code' => 'gone_provider', 'label' => 'gone_provider'], $features[1]['setting']['pinnedTo']);
        self::assertStringNotContainsString('other-model', (string) json_encode($features, JSON_THROW_ON_ERROR));
    }

    public function testTheItemAnswersTheSliceAsItsStateAndSavesThroughItsOwnEndpoint(): void
    {
        $item = new FeaturesItem($this->featuresSlice());

        self::assertSame('features', $item->getId());
        self::assertSame('Hryvinskyi_Llm::setup', $item->getAclResource());
        self::assertSame(['save' => 'hryvinskyi_llm/wizard/saveFeatures'], $item->getEndpoints());
        self::assertSame($this->featuresSlice()->build(), $item->state());
    }

    /**
     * The slice the browser code is built against
     *
     * @return array<mixed>
     */
    private static function contractFeatures(): array
    {
        $decoded = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/_contract/features-slice.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        self::assertIsArray($decoded);

        return $decoded;
    }
}
