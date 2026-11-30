<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Model\Wizard\ManualPriceMerge;
use PHPUnit\Framework\TestCase;

/**
 * The prices the wizard sends replace a model's row where it stands, add a row for a model without one, and take a
 * model's row away when both prices are empty; every other stored row stays as stored
 */
class ManualPriceMergeTest extends TestCase
{
    private const STORED = [
        '__empty' => '',
        '_a' => ['model' => 'model-a', 'price_in' => '1', 'price_out' => '2'],
        '_b' => ['model' => 'model-b', 'price_in' => '3', 'price_out' => '4'],
        '_c' => ['model' => 'model-c', 'price_in' => '5', 'price_out' => '6'],
    ];

    public function testAModelsRowIsReplacedWhereItStandsAndTheOtherRowsAreKept(): void
    {
        $merged = (new ManualPriceMerge())->merged(self::STORED, ['model-b' => ['in' => ' 0.25 ', 'out' => '1']]);

        self::assertSame(
            [
                '_a' => ['model' => 'model-a', 'price_in' => '1', 'price_out' => '2'],
                '_b' => ['model' => 'model-b', 'price_in' => '0.25', 'price_out' => '1'],
                '_c' => ['model' => 'model-c', 'price_in' => '5', 'price_out' => '6'],
            ],
            $merged
        );
    }

    public function testTwoEmptyPricesTakeTheModelsRowAway(): void
    {
        $merged = (new ManualPriceMerge())->merged(self::STORED, ['model-a' => ['in' => '', 'out' => ' ']]);

        self::assertSame(['_b', '_c'], array_keys($merged));
    }

    public function testAModelWithoutARowGetsOneAtTheEndUnderAKeyOfItsOwn(): void
    {
        $merge = new ManualPriceMerge();

        $once = $merge->merged(self::STORED, ['model-new' => ['in' => '1.5', 'out' => '6']]);
        $twice = $merge->merged($once, ['model-new' => ['in' => '1.5', 'out' => '6']]);

        self::assertSame(['_a', '_b', '_c'], array_slice(array_keys($once), 0, 3));
        self::assertSame(
            ['model' => 'model-new', 'price_in' => '1.5', 'price_out' => '6'],
            array_values($once)[3] ?? null
        );
        self::assertSame($once, $twice);
    }

    public function testAModelWithoutARowSentWithTwoEmptyPricesAddsNothing(): void
    {
        $merged = (new ManualPriceMerge())->merged(self::STORED, ['model-new' => ['in' => '', 'out' => '']]);

        self::assertSame(['_a', '_b', '_c'], array_keys($merged));
    }

    public function testAModelGivenTwiceInTheStoredRowsKeepsOneRow(): void
    {
        $stored = [
            '_a' => ['model' => 'model-a', 'price_in' => '1', 'price_out' => '2'],
            '_a2' => ['model' => 'model-a', 'price_in' => '9', 'price_out' => '9'],
            'odd' => 'not a row',
        ];

        $merged = (new ManualPriceMerge())->merged($stored, ['model-a' => ['in' => '7', 'out' => '8']]);

        self::assertSame(
            ['_a' => ['model' => 'model-a', 'price_in' => '7', 'price_out' => '8'], 'odd' => 'not a row'],
            $merged
        );
    }
}
