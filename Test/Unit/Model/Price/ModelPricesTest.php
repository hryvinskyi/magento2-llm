<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Price;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Price\ManualPriceRows;
use Hryvinskyi\Llm\Model\Price\ModelPrices;
use Hryvinskyi\Llm\Model\Settings\ConfigProviderSettings;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\PriceQuoteFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ScopeConfig;
use Magento\Framework\Serialize\Serializer\Json;
use PHPUnit\Framework\TestCase;

/**
 * A model's price: the catalogue first, then the merchant's manual prices by exact id, else none
 */
class ModelPricesTest extends TestCase
{
    use DeclaresPricedCatalogue;

    /**
     * @var ProviderSettings
     */
    private ProviderSettings $settings;

    /**
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->settings = new ProviderSettings();
        $this->logger = new Logger();
    }

    public function testTheCatalogueAnswersForAModelItPricesEvenWhenAManualRowExists(): void
    {
        $this->settings->setManualPriceRows('acme', [
            '_1' => ['model' => 'acme-priced', 'price_in' => '99', 'price_out' => '99'],
        ]);

        $quote = $this->prices()->priceOf('acme', 'acme-priced');

        self::assertNotNull($quote);
        self::assertSame(PriceSource::Catalogue, $quote->getSource());
        self::assertSame(1250, $quote->getPrice()->getInputNanoPerToken());
        self::assertSame(5000, $quote->getPrice()->getOutputNanoPerToken());
        self::assertSame('2026-11-14', $quote->getAsOf());
    }

    public function testTheCatalogueAnswersForAnAliasOfAModelItPrices(): void
    {
        self::assertSame(
            PriceSource::Catalogue,
            $this->prices()->priceOf('acme', 'acme-priced-20260101')?->getSource()
        );
    }

    public function testAManualPriceAnswersForAModelOnlyTheRowsKnow(): void
    {
        $this->settings->setManualPriceRows('acme', [
            '_1' => ['model' => 'acme-custom', 'price_in' => '1.25', 'price_out' => '0.075'],
            '_2' => ['model' => 'acme-unpriced', 'price_in' => '3', 'price_out' => '15'],
        ]);

        $custom = $this->prices()->priceOf('acme', 'acme-custom');
        $listed = $this->prices()->priceOf('acme', 'acme-unpriced');

        self::assertNotNull($custom);
        self::assertSame(PriceSource::Manual, $custom->getSource());
        self::assertSame(1250, $custom->getPrice()->getInputNanoPerToken());
        self::assertSame(75, $custom->getPrice()->getOutputNanoPerToken());
        self::assertSame('', $custom->getAsOf());
        self::assertNotNull($listed);
        self::assertSame(PriceSource::Manual, $listed->getSource());
        self::assertSame(15000, $listed->getPrice()->getOutputNanoPerToken());
    }

    public function testAManualPriceIsFoundByItsExactIdOnly(): void
    {
        $this->settings->setManualPriceRows('plain', [
            '_1' => ['model' => 'plain-model', 'price_in' => '1', 'price_out' => '2'],
        ]);

        self::assertNotNull($this->prices()->priceOf('plain', 'plain-model'));
        self::assertNull($this->prices()->priceOf('plain', 'plain-model-2026'));
        self::assertNull($this->prices()->priceOf('plain', 'Plain-Model'));
    }

    public function testAModelNeitherPricesIsUnpriced(): void
    {
        self::assertNull($this->prices()->priceOf('acme', 'acme-unpriced'));
        self::assertNull($this->prices()->priceOf('plain', 'anything'));
        self::assertNull($this->prices()->priceOf('not_declared', 'anything'));
    }

    public function testAHandEditedInvalidRowIsIgnoredAndLoggedOncePerProvider(): void
    {
        $this->settings->setManualPriceRows('plain', [
            '_1' => ['model' => 'plain-good', 'price_in' => '1', 'price_out' => '2'],
            '_2' => ['model' => 'plain-bad', 'price_in' => '1,5', 'price_out' => '2'],
        ]);
        $prices = $this->prices();

        self::assertNull($prices->priceOf('plain', 'plain-bad'));
        self::assertNotNull($prices->priceOf('plain', 'plain-good'));
        self::assertCount(1, $this->logger->lines);
        self::assertStringContainsString('"provider":"plain"', $this->logger->lines[0]);
        self::assertStringContainsString('"ignored_rows":1', $this->logger->lines[0]);
        self::assertStringNotContainsString('plain-bad', $this->logger->lines[0]);
    }

    public function testAStoredValueThatIsNotRowsGivesNoManualPriceAndIsLogged(): void
    {
        $this->settings->setManualPriceRows('plain', null);

        self::assertNull($this->prices()->priceOf('plain', 'plain-model'));
        self::assertCount(1, $this->logger->lines);
    }

    public function testTheRowsAreReadFromThePublishedPathAsThePlatformStoresThem(): void
    {
        $path = (new ProviderPaths())->path('plain', ProviderPaths::MANUAL_PRICES);
        $stored = new ScopeConfig([
            $path => '{"_1":{"model":"plain-model","price_in":"2.5","price_out":"10"}}',
        ]);
        $reader = new ConfigProviderSettings($stored, new ProviderPaths(), new Json());
        $prices = new ModelPrices(
            self::catalogue(),
            new ManualPriceRows($reader, self::rules(), $this->logger),
            new PriceQuoteFactory()
        );

        $fromJson = $prices->priceOf('plain', 'plain-model');
        self::assertNotNull($fromJson);
        self::assertSame(2500, $fromJson->getPrice()->getInputNanoPerToken());

        $stored->values[$path] = '{not json';
        self::assertNull($reader->manualPriceRows('plain'));
        $stored->values[$path] = '';
        self::assertSame([], $reader->manualPriceRows('plain'));
        $stored->values[$path] = ['_1' => ['model' => 'plain-model', 'price_in' => '1', 'price_out' => '1']];
        $fromArray = $prices->priceOf('plain', 'plain-model');
        self::assertNotNull($fromArray);
        self::assertSame(1000, $fromArray->getPrice()->getInputNanoPerToken());
    }

    /**
     * Model prices over the declared catalogue and the settings fake
     *
     * @return ModelPrices
     */
    private function prices(): ModelPrices
    {
        return new ModelPrices(
            self::catalogue(),
            new ManualPriceRows($this->settings, self::rules(), $this->logger),
            new PriceQuoteFactory()
        );
    }
}
