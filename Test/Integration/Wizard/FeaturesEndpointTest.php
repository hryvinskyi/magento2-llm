<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Api\Data\FeatureSettingInterface;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Model\Wizard\FeaturesItem;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSaver;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSlice;
use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The wizard's features endpoint through the real admin, container and database, with test features declared the way
 * another module declares them
 *
 * A save stores each feature's switch, tier and daily limit, keeps a provider and a model the configuration page
 * pinned the feature to and the stored limit when none is sent, and answers the features as now stored. A key no
 * feature is registered under, or a limit out of range, refuses the whole request with 400 and stores nothing. The
 * parent class adds the access tests of the endpoint.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class FeaturesEndpointTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;

    private const SAVE = 'backend/hryvinskyi_llm/wizard/saveFeatures';

    /**
     * Shared services that hold the feature registry through the features' settings or presentations
     *
     * @var list<class-string>
     */
    private const HOLDERS = [FeaturesSlice::class, FeaturesSaver::class, FeaturesItem::class];

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::setup';

    /**
     * @var string
     */
    protected $uri = self::SAVE;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * Declare the test features once the admin is signed in, and ask as the browser does: the parent's access tests
     * send an empty list, which saves nothing
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->declareTestProviders();
        $this->forgetHolders();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['features' => []]);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->forgetHolders();
        $this->forgetTestProviders();
        parent::tearDown();
    }

    public function testASaveStoresEachSwitchTierAndLimitAndKeepsWhatThePageSet(): void
    {
        $this->settings()->save(
            $this->service(FeatureSettingFactoryInterface::class)
                ->create('test_write', false, 'test_provider', 'chosen-model', 10)
        );

        $answer = $this->post(self::SAVE, ['features' => [
            ['key' => 'test_write', 'enabled' => true, 'tier' => 'stronger', 'dailyLimit' => 50],
            ['key' => 'test_decide', 'enabled' => true, 'tier' => 'default', 'dailyLimit' => null],
        ]]);

        $write = $this->settings()->get('test_write');
        self::assertTrue($write->isEnabled());
        self::assertSame(ModelTier::Stronger, $write->getTier());
        self::assertSame(50, $write->getDailyLimit());
        self::assertSame('test_provider', $write->getProviderCode());
        self::assertSame('chosen-model', $write->getModel());
        $decide = $this->settings()->get('test_decide');
        self::assertTrue($decide->isEnabled());
        self::assertSame(ModelTier::Default, $decide->getTier());
        self::assertNull($decide->getDailyLimit());

        $features = $answer['features'] ?? null;
        self::assertIsArray($features);
        $settings = array_column($features, 'setting', 'key');
        self::assertSame(
            [
                'enabled' => true,
                'tier' => 'stronger',
                'dailyLimit' => 50,
                'pinnedTo' => ['code' => 'test_provider', 'label' => 'Test provider'],
            ],
            $settings['test_write'] ?? null
        );
        self::assertSame(true, $this->at($settings, 'test_decide', 'enabled'));
        self::assertNull($this->at($settings, 'test_decide', 'pinnedTo'));
    }

    public function testSavingTheSameFeaturesAgainLeavesTheSameSettings(): void
    {
        $body = ['features' => [['key' => 'test_write', 'enabled' => true, 'tier' => 'default', 'dailyLimit' => 25]]];

        $first = $this->post(self::SAVE, $body);
        $stored = $this->described($this->settings()->get('test_write'));
        $second = $this->post(self::SAVE, $body);

        self::assertSame($first, $second);
        self::assertSame($stored, $this->described($this->settings()->get('test_write')));
        self::assertSame([true, 'default', 25, null, null], $stored);
    }

    public function testAnUnknownFeatureOrALimitOutOfRangeRefusesTheWholeRequestAndStoresNothing(): void
    {
        $before = $this->allDescribed();

        self::assertSame(['error' => 'unknown_feature'], $this->post(self::SAVE, ['features' => [
            ['key' => 'test_write', 'enabled' => true, 'tier' => 'default', 'dailyLimit' => 5],
            ['key' => 'gone_feature', 'enabled' => true, 'tier' => 'default', 'dailyLimit' => null],
        ]], 400));
        self::assertSame(['error' => 'daily_limit'], $this->post(self::SAVE, ['features' => [
            ['key' => 'test_write', 'enabled' => true, 'tier' => 'default', 'dailyLimit' => 0],
        ]], 400));
        self::assertSame(['error' => 'daily_limit'], $this->post(self::SAVE, ['features' => [
            ['key' => 'test_write', 'enabled' => true, 'tier' => 'default', 'dailyLimit' => 1000001],
        ]], 400));
        self::assertSame(['error' => 'features'], $this->post(self::SAVE, ['features' => 'test_write'], 400));

        self::assertSame($before, $this->allDescribed());
    }

    /**
     * A setting as the values a test compares: on, tier, daily limit, provider and model
     *
     * @param FeatureSettingInterface $setting
     * @return array{bool, string, int|null, string|null, string|null}
     */
    private function described(FeatureSettingInterface $setting): array
    {
        return [
            $setting->isEnabled(),
            $setting->getTier()->value,
            $setting->getDailyLimit(),
            $setting->getProviderCode(),
            $setting->getModel(),
        ];
    }

    /**
     * Every feature's setting as the values a test compares, by feature key
     *
     * @return array<string, array{bool, string, int|null, string|null, string|null}>
     */
    private function allDescribed(): array
    {
        return array_map(
            fn (FeatureSettingInterface $setting): array => $this->described($setting),
            $this->settings()->all()
        );
    }

    /**
     * The feature settings as the container builds them now
     *
     * @return FeatureSettingRepositoryInterface
     */
    private function settings(): FeatureSettingRepositoryInterface
    {
        return $this->service(FeatureSettingRepositoryInterface::class);
    }

    /**
     * Drop the shared wizard services that hold the feature registry
     *
     * @return void
     */
    private function forgetHolders(): void
    {
        foreach (self::HOLDERS as $holder) {
            $this->testObjectManager()->removeSharedInstance($holder);
        }
    }
}
