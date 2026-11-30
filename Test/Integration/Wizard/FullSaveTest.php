<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\ModelPricesInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Wizard\CatalogueSlice;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSaver;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSlice;
use Hryvinskyi\Llm\Model\Wizard\FeaturesItem;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSaver;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSlice;
use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Magento\Config\Model\Config\Structure;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * Everything the AI models wizard sends when the review is saved, through the real admin, container and database:
 * the connection with a typed default and stronger model and the prices of the default one, the features, and the
 * limits through the wizard package's save endpoint; afterwards every value is stored where the configuration page
 * and the feature settings read it
 *
 * The test providers and features are declared through the object manager the way another module declares them, and
 * the custom test provider's settings group is added to the configuration page's structure. The parent class adds
 * the access tests of the features endpoint.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class FullSaveTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;
    use DeclaresTheCustomProvidersGroup;

    private const CONNECTION = 'backend/hryvinskyi_llm/wizard/saveConnection';
    private const FEATURES = 'backend/hryvinskyi_llm/wizard/saveFeatures';
    private const SETTINGS = 'backend/hryvinskyi_setup_wizard/wizard/save/id/ai_models';
    private const KEY = 'sk-test-wizard-review-8e3a';
    private const GROUP = 'hryvinskyi_llm/provider_test_custom/';

    /**
     * Shared wizard and price services that hold a registry, the stored prices or the page's structure
     *
     * @var list<class-string>
     */
    private const HOLDERS = [
        ManualPriceRules::class,
        ManualPriceRows::class,
        ModelPrices::class,
        CatalogueSlice::class,
        ConnectionSlice::class,
        ConnectionSaver::class,
        FeaturesSlice::class,
        FeaturesSaver::class,
        FeaturesItem::class,
        Structure::class,
    ];

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::setup';

    /**
     * @var string
     */
    protected $uri = self::FEATURES;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * Declare the test providers and the custom provider's settings group once the admin is signed in, and ask as
     * the browser does: the parent's access tests send an empty list of features, which saves nothing
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->declareTestProviders();
        $this->forgetHolders();
        $this->declareTheCustomProvidersGroup();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['features' => []]);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->forgetHolders();
        $this->forgetTestProviders();
        $this->service(ReinitableConfigInterface::class)->reinit();
        parent::tearDown();
    }

    public function testEveryValueOfTheReviewIsStoredWhereItIsRead(): void
    {
        $this->post(self::CONNECTION, [
            'provider' => 'test_custom',
            'endpoint' => 'https://models.test.example/v1',
            'credential' => self::KEY,
            'model' => 'own-model',
            'strongModel' => 'own-strong-model',
            'prices' => ['own-model' => ['in' => '1', 'out' => '5']],
        ]);
        $this->post(self::FEATURES, ['features' => [
            ['key' => 'test_write', 'enabled' => true, 'tier' => 'stronger', 'dailyLimit' => 100],
            ['key' => 'test_decide', 'enabled' => false, 'tier' => 'default', 'dailyLimit' => null],
        ]]);
        $settings = $this->post(self::SETTINGS, ['changes' => [
            $this->set('monthly_budget', '5'),
            $this->set('at_limit', 'pause'),
            $this->set('warn_80', true),
            $this->set('max_output_tokens', '400'),
            $this->set('timeout', '20'),
        ]]);

        self::assertIsArray($settings['results'] ?? null);
        self::assertSame(array_fill(0, 5, 'saved'), array_column($settings['results'], 'status'));
        $expected = [
            'hryvinskyi_llm/general/enabled' => '1',
            'hryvinskyi_llm/writing/provider' => 'test_custom',
            'hryvinskyi_llm/decision/provider' => 'test_custom',
            self::GROUP . 'endpoint' => 'https://models.test.example/v1',
            self::GROUP . 'model' => 'own-model',
            self::GROUP . 'strong_model' => 'own-strong-model',
            'hryvinskyi_llm/limits/monthly_budget' => '5',
            'hryvinskyi_llm/limits/at_limit' => 'pause',
            'hryvinskyi_llm/limits/warn_80' => '1',
            'hryvinskyi_llm/limits/max_output_tokens' => '400',
            'hryvinskyi_llm/limits/timeout' => '20',
        ];
        ksort($expected);
        $rows = $this->rows();
        $stored = array_intersect_key($rows, $expected);
        ksort($stored);
        self::assertSame($expected, $stored);
        self::assertNotSame(self::KEY, $rows[self::GROUP . 'credential'] ?? self::KEY);

        $this->service(ReinitableConfigInterface::class)->reinit();
        $this->forgetHolders();
        $this->forgetHoldersOfRegistries();
        $status = $this->service(ProviderStatusInterface::class)->of('test_custom');
        self::assertTrue($status->isUsable(), (string) $status->getRefusal()?->value);
        self::assertSame(
            PriceSource::Manual,
            $this->service(ModelPricesInterface::class)->priceOf('test_custom', 'own-model')?->getSource()
        );
        $features = $this->service(FeatureSettingRepositoryInterface::class);
        $write = $features->get('test_write');
        self::assertTrue($write->isEnabled());
        self::assertSame(ModelTier::Stronger, $write->getTier());
        self::assertSame(100, $write->getDailyLimit());
        self::assertFalse($features->get('test_decide')->isEnabled());
    }

    /**
     * A `set` change of the settings save body at the default scope
     *
     * @param string $key
     * @param mixed $value
     * @return array<string, mixed>
     */
    private function set(string $key, mixed $value): array
    {
        return ['scope' => 'default', 'key' => $key, 'op' => 'set', 'value' => $value];
    }

    /**
     * Drop the shared services that hold a registry, the stored prices or the page's structure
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
