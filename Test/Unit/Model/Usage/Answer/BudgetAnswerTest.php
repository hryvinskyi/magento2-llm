<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Data\ModelPrice;
use Hryvinskyi\Llm\Model\Data\PriceQuote;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Usage\Answer\BudgetAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\ProviderModels;
use Hryvinskyi\Llm\Model\Usage\Answer\UtcTimes;
use Hryvinskyi\Llm\Model\Usage\MonthFigures;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPrices;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use PHPUnit\Framework\TestCase;

/**
 * The budget block carries the month's money as the read side figured it, and where the price of the selected
 * provider's default model comes from: the catalogue with its date, the admin's manual prices, or none — and only for
 * none is the budget inactive because the model is unpriced
 */
class BudgetAnswerTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * @var ModelPrices
     */
    private ModelPrices $prices;

    /**
     * @var ProviderSettings
     */
    private ProviderSettings $providerSettings;

    protected function setUp(): void
    {
        $this->prices = new ModelPrices();
        $this->providerSettings = new ProviderSettings();
    }

    public function testTheMonthsMoneyIsCarriedAsTheReadSideFiguredIt(): void
    {
        $budget = $this->answer('test_writer')->of($this->month());

        self::assertSame(3_420_000_000, $budget['spentNano']);
        self::assertSame(5_000_000_000, $budget['budgetNano']);
        self::assertSame('pause', $budget['policy']);
        self::assertSame(0.684, $budget['shareUsed']);
        self::assertSame('2026-12-01T00:00:00Z', $budget['resetsAt']);
        self::assertSame(7_330_000_000, $budget['projectedNano']);
        self::assertSame('2026-11-21', $budget['runsOutOn']);
        self::assertSame(3, $budget['unpricedCalls']);
        self::assertTrue($budget['warnsAt80']);
    }

    public function testCataloguePricesFollowTheWritingProviderOrTheConversationProviderWhenItIsTheOnlyDefault(): void
    {
        $this->prices->quotes['test_writer/writer-model'] = new PriceQuote(
            new ModelPrice(1000, 5000),
            PriceSource::Catalogue,
            '2026-11-01'
        );
        $this->prices->quotes['test_both/both-model'] = new PriceQuote(
            new ModelPrice(1200, 3400),
            PriceSource::Catalogue,
            '2026-11-02'
        );

        $budget = $this->answer('test_writer', 'test_both')->of($this->month());

        self::assertSame('writer-model', $budget['model']);
        self::assertSame('catalogue', $budget['priceSource']);
        self::assertSame('2026-11-01', $budget['pricesAsOf']);
        self::assertFalse($budget['inactiveUnpriced']);

        $budget = $this->answer('', 'test_both')->of($this->month());

        self::assertSame('both-model', $budget['model']);
        self::assertSame('catalogue', $budget['priceSource']);
        self::assertSame('2026-11-02', $budget['pricesAsOf']);
        self::assertFalse($budget['inactiveUnpriced']);
    }

    public function testAManuallyPricedDefaultModelNamesTheAdminsPricesWithoutADate(): void
    {
        $this->providerSettings->set('test_writer', 'sk-test', '', 'own-model');
        $this->prices->price('test_writer', 'own-model', 1250, 5000, PriceSource::Manual);

        $budget = $this->answer('test_writer')->of($this->month());

        self::assertSame('own-model', $budget['model']);
        self::assertSame('manual', $budget['priceSource']);
        self::assertNull($budget['pricesAsOf']);
        self::assertFalse($budget['inactiveUnpriced']);
    }

    public function testAnUnpricedDefaultModelMakesTheBudgetInactive(): void
    {
        $budget = $this->answer('test_writer')->of($this->month());

        self::assertSame('writer-model', $budget['model']);
        self::assertSame('none', $budget['priceSource']);
        self::assertNull($budget['pricesAsOf']);
        self::assertTrue($budget['inactiveUnpriced']);
    }

    public function testWithoutEitherDefaultProviderThereIsNoPricingContext(): void
    {
        $budget = $this->answer('')->of($this->month());

        self::assertNull($budget['model']);
        self::assertSame('none', $budget['priceSource']);
        self::assertFalse($budget['inactiveUnpriced']);
    }

    /**
     * The budget block over the configured default providers
     *
     * @param string $writer
     * @param string $conversation
     * @return BudgetAnswer
     */
    private function answer(string $writer, string $conversation = ''): BudgetAnswer
    {
        return new BudgetAnswer(
            new ModuleSettings(true, ['writing' => $writer, 'conversation' => $conversation]),
            new ProviderModels(
                self::testProviders(),
                $this->providerSettings,
                new EffectiveModel($this->providerSettings)
            ),
            $this->prices,
            new BudgetSettings(5_000_000_000, AtLimitPolicy::Pause, true),
            new UtcTimes()
        );
    }

    /**
     * November with $3.42 spent of $5.00
     *
     * @return MonthFigures
     */
    private function month(): MonthFigures
    {
        return new MonthFigures(
            '2026-11',
            1284,
            7,
            412_300,
            76_900,
            3,
            3_420_000_000,
            AtLimitPolicy::Pause,
            '2026-12-01 00:00:00',
            7_330_000_000,
            5_000_000_000,
            0.684,
            '2026-11-21'
        );
    }
}
