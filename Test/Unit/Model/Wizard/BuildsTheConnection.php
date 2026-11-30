<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Model\Saving\ConfigGroupsBuilder;
use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Provider\CatalogueDeclaration;
use Hryvinskyi\Llm\Model\Provider\ModelCatalogue;
use Hryvinskyi\Llm\Model\Provider\PriceDecimal;
use Hryvinskyi\Llm\Model\Provider\PresentationDeclaration;
use Hryvinskyi\Llm\Model\Provider\ProviderPresentations;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Hryvinskyi\Llm\Model\Wizard\CatalogueSlice;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLinks;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLocks;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSaver;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSlice;
use Hryvinskyi\Llm\Model\Wizard\ManualPriceMerge;
use Hryvinskyi\Llm\Model\Wizard\ProviderOffers;
use Hryvinskyi\Llm\Test\Unit\Fake\FeaturePresentationFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelInfoFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelListing;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPriceFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderPresentationFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\ProviderStatuses;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\ScopeIdFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\ScopeTree;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SectionWriter;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SettingLocks;
use Magento\Backend\Model\UrlInterface;

/**
 * The store the connection tests run against: the real registries, presentations, wording and save rules over
 * settings held in memory.
 *
 * Providers: `test_hosted` (writes, its own endpoint, presented first; its catalogue prices `hosted-small`, the
 * recommended one, at 1 / 5 dollars per million tokens and `hosted-large` at 3 / 15, as of 2026-11-14, and lists
 * `hosted-preview` without a price), `test_compatible` (writes, the merchant sets its endpoint, no catalogue) and
 * `test_decider` (decides only). Stored: `test_hosted` as the writing provider with a key and a model, `test_decider`
 * as the decision provider, the compatible provider's endpoint without a key and a manual price of
 * `compatible-small` at 0.2 / 0.8, the module switched off. Features: `test_decide` with no place to try it, then
 * `test_write` with one.
 */
trait BuildsTheConnection
{
    /**
     * The providers' settings in the store
     *
     * @var ProviderSettings
     */
    private ProviderSettings $providerSettings;

    /**
     * The module's settings in the store
     *
     * @var ModuleSettings
     */
    private ModuleSettings $moduleSettings;

    /**
     * Where each provider's key stands
     *
     * @var ProviderStatuses
     */
    private ProviderStatuses $statuses;

    /**
     * The key the store holds, which no answer may carry any part of
     *
     * @return string
     */
    private static function storedKey(): string
    {
        return 'tk-stored-0123456789abcdef';
    }

    /**
     * Fill the store as described above
     *
     * @return void
     */
    private function storeTheConnection(): void
    {
        $this->providerSettings = (new ProviderSettings())
            ->set('test_hosted', self::storedKey(), '', 'hosted-small')
            ->set('test_compatible', '', 'https://models.test.example/v1')
            ->setManualPriceRows('test_compatible', [
                '_1' => ['model' => 'compatible-small', 'price_in' => '0.2', 'price_out' => '0.8'],
            ]);
        $this->moduleSettings = new ModuleSettings(false, ['writing' => 'test_hosted', 'decision' => 'test_decider']);
        $this->statuses = (new ProviderStatuses())
            ->set('test_hosted', true)
            ->set('test_compatible', false, ConnectionRefusal::NoCredential);
    }

    /**
     * The test providers, the hosted one presented before the compatible one unless told otherwise
     *
     * @param int $hostedOrder
     * @param int $compatibleOrder
     * @return ProviderRegistry
     */
    private static function connectionProviders(int $hostedOrder = 10, int $compatibleOrder = 20): ProviderRegistry
    {
        return new ProviderRegistry(new ProviderFactory(), [
            'test_compatible' => [
                'label' => 'Test Compatible',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'requires_endpoint' => true,
                'presentation' => [
                    'description' => 'Any service that speaks the test protocol.',
                    'sort_order' => $compatibleOrder,
                ],
            ],
            'test_decider' => [
                'label' => 'Test Decider',
                'protocol' => 'test_protocol',
                'abilities' => ['decision'],
                'default_endpoint' => 'https://decider.test.example',
            ],
            'test_hosted' => [
                'label' => 'Test Hosted',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => 'https://hosted.test.example',
                'models' => [
                    'hosted-small' => [
                        'description' => 'Small and quick.',
                        'context_tokens' => 200000,
                        'price_in' => '1',
                        'price_out' => '5',
                        'recommended' => true,
                    ],
                    'hosted-large' => [
                        'description' => 'Stronger writing.',
                        'context_tokens' => 200000,
                        'price_in' => '3',
                        'price_out' => '15',
                        'aliases' => ['hosted-large-20261101'],
                    ],
                    'hosted-preview' => [],
                ],
                'prices_as_of' => '2026-11-14',
                'presentation' => [
                    'description' => 'A hosted test service.',
                    'icon' => 'cloud',
                    'key_hint' => 'tk-',
                    'console_hint' => 'Create a key in the test console.',
                    'sort_order' => $hostedOrder,
                ],
            ],
        ]);
    }

    /**
     * The connection's slice over the store
     *
     * @param SettingLocks|null $locks
     * @param ProviderRegistry|null $providers
     * @param bool $tryable Whether a feature declares a place to try it
     * @return ConnectionSlice
     */
    private function connectionSlice(
        ?SettingLocks $locks = null,
        ?ProviderRegistry $providers = null,
        bool $tryable = true
    ): ConnectionSlice {
        $providers ??= self::connectionProviders();
        $offers = new ProviderOffers(
            $providers,
            new ProviderPresentations($providers, new PresentationDeclaration(new ProviderPresentationFactory())),
            $this->statuses,
            $this->providerSettings,
            new ListingPool(['test_protocol' => new ModelListing()]),
            $this->connectionLocks($locks ?? new SettingLocks()),
            new ProviderPaths()
        );

        return new ConnectionSlice(
            $offers,
            $providers,
            $this->moduleSettings,
            $this->providerSettings,
            $this->connectionLinks($tryable),
            new CatalogueSlice(
                self::modelCatalogue($providers),
                new ManualPriceRows(
                    $this->providerSettings,
                    new ManualPriceRules(new PriceDecimal(), self::modelCatalogue($providers), new ModelPriceFactory()),
                    new Logger()
                )
            )
        );
    }

    /**
     * The catalogues the providers declare
     *
     * @param ProviderRegistry $providers
     * @return ModelCatalogue
     */
    private static function modelCatalogue(ProviderRegistry $providers): ModelCatalogue
    {
        return new ModelCatalogue(
            $providers,
            new CatalogueDeclaration(new ModelInfoFactory(), new ModelPriceFactory(), new PriceDecimal())
        );
    }

    /**
     * The connection saver over the store, writing through the given writer
     *
     * @param SectionWriter $writer
     * @param SettingLocks|null $locks
     * @return ConnectionSaver
     */
    private function connectionSaver(SectionWriter $writer, ?SettingLocks $locks = null): ConnectionSaver
    {
        return new ConnectionSaver(
            self::connectionProviders(),
            $this->providerSettings,
            new EndpointRules(),
            $this->connectionLocks($locks ?? new SettingLocks()),
            new ProviderPaths(),
            new ConfigGroupsBuilder(),
            $writer,
            new ScopeIdFactory(),
            new ManualPriceMerge(),
            new ManualPriceRules(
                new PriceDecimal(),
                self::modelCatalogue(self::connectionProviders()),
                new ModelPriceFactory()
            )
        );
    }

    /**
     * The connection's locks over the deployment's fixed settings
     *
     * @param SettingLocks $locks
     * @return ConnectionLocks
     */
    private function connectionLocks(SettingLocks $locks): ConnectionLocks
    {
        return new ConnectionLocks($locks, new ScopeTree());
    }

    /**
     * The links, over an admin whose addresses carry a test secret key
     *
     * @param bool $tryable
     * @return ConnectionLinks
     */
    private function connectionLinks(bool $tryable): ConnectionLinks
    {
        $urls = $this->createMock(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route): string => 'https://admin.test/admin/' . $route . '/key/0a1b2c/'
        );
        $features = [
            'test_decide' => new Feature('test_decide', 'Test decide', 'decision', 'Test_Module', 'A test text.'),
        ];
        $features['test_write'] = $tryable
            ? new Feature(
                'test_write',
                'Test write',
                'writing',
                'Test_Module',
                'A test text.',
                tryRoute: 'test/try/index',
                tryLabel: 'Open the test page'
            )
            : new Feature('test_write', 'Test write', 'writing', 'Test_Module', 'A test text.');
        $registry = new FeatureRegistry($features);

        return new ConnectionLinks(
            $urls,
            $registry,
            new FeaturePresentations($registry, new FeaturePresentationFactory(), new Logger())
        );
    }

    /**
     * The slice the browser code is built against
     *
     * @return array<mixed>
     */
    private static function contractSlice(): array
    {
        $decoded = json_decode(
            (string) file_get_contents(dirname(__DIR__, 3) . '/_contract/connection-slice.json'),
            true,
            flags: JSON_THROW_ON_ERROR
        );
        self::assertIsArray($decoded);

        return $decoded;
    }
}
