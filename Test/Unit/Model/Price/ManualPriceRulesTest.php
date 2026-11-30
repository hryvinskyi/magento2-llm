<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Price;

use Hryvinskyi\Llm\Model\Price\ManualPriceRefusal;
use Hryvinskyi\Llm\Model\Price\ManualPriceRefusedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A save of manual prices is refused at the first row that breaks a rule, naming the row; stored rows that break
 * one are left out and counted
 */
class ManualPriceRulesTest extends TestCase
{
    use DeclaresPricedCatalogue;

    public function testValidRowsAreKeptByTheirKeysAndEmptyRowsAndTheTemplateAreDropped(): void
    {
        $checked = self::rules()->checked('acme', [
            '_1' => ['model' => ' acme-custom ', 'price_in' => '0', 'price_out' => '1.25'],
            '_2' => ['model' => '', 'price_in' => '', 'price_out' => ''],
            '_3' => ['model' => 'acme-unpriced', 'price_in' => '10000', 'price_out' => '0.075'],
            '__empty' => '',
        ]);

        self::assertSame(
            [
                '_1' => ['model' => 'acme-custom', 'price_in' => '0', 'price_out' => '1.25'],
                '_3' => ['model' => 'acme-unpriced', 'price_in' => '10000', 'price_out' => '0.075'],
            ],
            $checked
        );
    }

    public function testAnEmptyTableIsAccepted(): void
    {
        self::assertSame([], self::rules()->checked('acme', []));
        self::assertSame([], self::rules()->checked('acme', ['__empty' => '']));
    }

    /**
     * @param array<string, string> $row
     * @param ManualPriceRefusal $reason
     */
    #[DataProvider('refusedRows')]
    public function testARowThatBreaksARuleIsRefusedNamingTheRow(array $row, ManualPriceRefusal $reason): void
    {
        $rows = [
            '_1' => ['model' => 'acme-custom', 'price_in' => '1', 'price_out' => '2'],
            '_2' => ['model' => '', 'price_in' => '', 'price_out' => ''],
            '_3' => $row,
        ];

        try {
            self::rules()->checked('acme', $rows);
            self::fail('The row should have been refused.');
        } catch (ManualPriceRefusedException $exception) {
            self::assertSame($reason, $exception->getReason());
            self::assertSame(3, $exception->getRow());
        }
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: ManualPriceRefusal}>
     */
    public static function refusedRows(): array
    {
        $row = static fn (string $model, string $in, string $out): array => [
            'model' => $model,
            'price_in' => $in,
            'price_out' => $out,
        ];

        return [
            'a model id with a space' => [$row('acme custom', '1', '2'), ManualPriceRefusal::ModelId],
            'prices without a model id' => [$row('', '1', '2'), ManualPriceRefusal::ModelId],
            'a decimal comma' => [$row('acme-other', '1,5', '2'), ManualPriceRefusal::Price],
            'a negative price' => [$row('acme-other', '1', '-1'), ManualPriceRefusal::Price],
            'four decimals' => [$row('acme-other', '0.0001', '2'), ManualPriceRefusal::Price],
            'a price in words' => [$row('acme-other', 'free', '2'), ManualPriceRefusal::Price],
            'above ten thousand dollars' => [$row('acme-other', '1', '10000.001'), ManualPriceRefusal::PriceTooHigh],
            'only an input price' => [$row('acme-other', '1', ''), ManualPriceRefusal::BothPrices],
            'only an output price' => [$row('acme-other', '', '2'), ManualPriceRefusal::BothPrices],
            'a model id without prices' => [$row('acme-other', '', ''), ManualPriceRefusal::BothPrices],
            'a model id given twice' => [$row('acme-custom', '3', '4'), ManualPriceRefusal::Duplicate],
            'a model the catalogue prices' => [$row('acme-priced', '3', '4'), ManualPriceRefusal::CataloguePriced],
            'an alias of a model the catalogue prices' => [
                $row('acme-priced-20260101', '3', '4'),
                ManualPriceRefusal::CataloguePriced,
            ],
        ];
    }

    public function testARefusalNamesTheModelOnlyWhenItIsAModelName(): void
    {
        try {
            self::rules()->checked('acme', ['_1' => ['model' => 'acme-priced', 'price_in' => '1', 'price_out' => '2']]);
            self::fail('The row should have been refused.');
        } catch (ManualPriceRefusedException $exception) {
            self::assertSame('acme-priced', $exception->getModel());
        }
        try {
            self::rules()->checked('acme', ['_1' => ['model' => 'sk key', 'price_in' => '1', 'price_out' => '2']]);
            self::fail('The row should have been refused.');
        } catch (ManualPriceRefusedException $exception) {
            self::assertSame('', $exception->getModel());
            self::assertStringNotContainsString('sk key', $exception->getMessage());
        }
    }

    public function testTwentyRowsAreAcceptedAndTwentyOneRefused(): void
    {
        self::assertCount(20, self::rules()->checked('acme', self::rowsOf(20)));

        try {
            self::rules()->checked('acme', self::rowsOf(21));
            self::fail('Twenty-one rows should have been refused.');
        } catch (ManualPriceRefusedException $exception) {
            self::assertSame(ManualPriceRefusal::TooManyRows, $exception->getReason());
            self::assertSame(0, $exception->getRow());
        }
    }

    public function testAModelOnlyListedByTheCatalogueWithoutAPriceMayBePricedByHand(): void
    {
        $row = ['model' => 'acme-unpriced', 'price_in' => '1', 'price_out' => '2'];

        self::assertCount(1, self::rules()->checked('acme', ['_1' => $row]));
    }

    public function testStoredRowsThatBreakARuleAreLeftOutAndCounted(): void
    {
        $reading = self::rules()->prices([
            '_1' => ['model' => 'acme-custom', 'price_in' => '1.25', 'price_out' => '5'],
            '_2' => ['model' => 'acme-custom', 'price_in' => '9', 'price_out' => '9'],
            '_3' => ['model' => 'acme-comma', 'price_in' => '1,5', 'price_out' => '2'],
            '_4' => 'not a row',
            '_5' => ['model' => '', 'price_in' => '', 'price_out' => ''],
            '_6' => ['model' => 'acme-cheap', 'price_in' => '0.075', 'price_out' => '0'],
        ]);

        self::assertSame(['acme-custom', 'acme-cheap'], array_keys($reading['prices']));
        self::assertSame(1250, $reading['prices']['acme-custom']->getInputNanoPerToken());
        self::assertSame(5000, $reading['prices']['acme-custom']->getOutputNanoPerToken());
        self::assertSame(75, $reading['prices']['acme-cheap']->getInputNanoPerToken());
        self::assertSame(0, $reading['prices']['acme-cheap']->getOutputNanoPerToken());
        self::assertSame(3, $reading['ignored']);
    }

    public function testStoredRowsAfterTheTwentiethAreLeftOut(): void
    {
        $reading = self::rules()->prices(self::rowsOf(22));

        self::assertCount(20, $reading['prices']);
        self::assertSame(2, $reading['ignored']);
        self::assertArrayNotHasKey('model-21', $reading['prices']);
    }

    /**
     * Valid rows of distinct models
     *
     * @param int $count
     * @return array<string, array<string, string>>
     */
    private static function rowsOf(int $count): array
    {
        $rows = [];
        for ($index = 1; $index <= $count; $index++) {
            $rows['_' . $index] = ['model' => 'model-' . $index, 'price_in' => '1', 'price_out' => '2'];
        }

        return $rows;
    }
}
