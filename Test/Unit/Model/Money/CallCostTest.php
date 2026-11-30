<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Money\CallCost;
use Hryvinskyi\Llm\Test\Unit\Fake\CostFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPriceFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\PriceQuoteFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A call's cost and reservation, in billionths of a US dollar, from the price it has when it is made
 */
class CallCostTest extends TestCase
{
    /**
     * 3 US dollars per million input tokens and 15 per million output tokens, in billionths per token
     */
    private const IN = 3000;
    private const OUT = 15000;

    public function testTheReportedUsageIsCountedAtThePrice(): void
    {
        $cost = $this->cost()->of(
            $this->quote(self::IN, self::OUT, PriceSource::Catalogue),
            Outcome::Answered,
            (new UsageFactory())->create(1000, 200),
            9999
        );

        self::assertSame(1000 * self::IN + 200 * self::OUT, $cost->getNano());
        self::assertFalse($cost->isEstimated());
        self::assertSame(PriceSource::Catalogue, $cost->getSource());
    }

    public function testAManualPriceCostsWhatAnEqualCataloguePriceCostsAndSaysWhereItCameFrom(): void
    {
        $usage = (new UsageFactory())->create(1234, 567);
        $catalogue = $this->cost()->of(
            $this->quote(self::IN, self::OUT, PriceSource::Catalogue),
            Outcome::Answered,
            $usage,
            0
        );
        $manual = $this->cost()->of(
            $this->quote(self::IN, self::OUT, PriceSource::Manual),
            Outcome::Answered,
            $usage,
            0
        );

        self::assertSame($catalogue->getNano(), $manual->getNano());
        self::assertSame(PriceSource::Manual, $manual->getSource());
    }

    public function testAnUnpricedCallHasNoCostAndNoSource(): void
    {
        $cost = $this->cost()->of(null, Outcome::Answered, (new UsageFactory())->create(1000, 200), 300);

        self::assertNull($cost->getNano());
        self::assertNull($cost->getSource());
        self::assertFalse($cost->isEstimated());
    }

    public function testACallThatTimedOutWithoutUsageCostsItsEstimatedInputAndIsMarkedEstimated(): void
    {
        $cost = $this->cost()->of(
            $this->quote(self::IN, self::OUT, PriceSource::Catalogue),
            Outcome::TimedOut,
            (new UsageFactory())->create(0, 0),
            300
        );

        self::assertSame(300 * self::IN, $cost->getNano());
        self::assertTrue($cost->isEstimated());
    }

    public function testACallThatTimedOutWithUsageReportedCostsTheUsage(): void
    {
        $cost = $this->cost()->of(
            $this->quote(self::IN, self::OUT, PriceSource::Catalogue),
            Outcome::TimedOut,
            (new UsageFactory())->create(10, 0),
            300
        );

        self::assertSame(10 * self::IN, $cost->getNano());
        self::assertFalse($cost->isEstimated());
    }

    #[DataProvider('failuresWithoutUsage')]
    public function testAFailureThatReportedNoUsageCostsNothing(Outcome $outcome): void
    {
        $cost = $this->cost()->of(
            $this->quote(self::IN, self::OUT, PriceSource::Catalogue),
            $outcome,
            (new UsageFactory())->create(0, 0),
            300
        );

        self::assertSame(0, $cost->getNano());
        self::assertFalse($cost->isEstimated());
        self::assertSame(PriceSource::Catalogue, $cost->getSource());
    }

    /**
     * A refused address, a connect failure, a refused key (401), a request to slow down (429) and a server
     * error (503) all end as failed with nothing reported; a refusal and an unreadable answer likewise
     *
     * @return array<string, array{0: Outcome}>
     */
    public static function failuresWithoutUsage(): array
    {
        return [
            'failed' => [Outcome::Failed],
            'refused' => [Outcome::Refused],
            'malformed' => [Outcome::Malformed],
        ];
    }

    public function testAMillionTokensAtSeventyFiveDollarsAMillionCostSeventyFiveDollars(): void
    {
        $cost = $this->cost()->of(
            $this->quote(75000, 75000, PriceSource::Catalogue),
            Outcome::Answered,
            (new UsageFactory())->create(1000000, 1000000),
            0
        );

        self::assertSame(150000000000, $cost->getNano());
    }

    public function testAnAmountTooLargeForAnIntegerIsHeldAtTheLargestOne(): void
    {
        $cost = $this->cost()->of(
            $this->quote(999999999, 999999999, PriceSource::Catalogue),
            Outcome::TimedOut,
            (new UsageFactory())->create(0, 0),
            PHP_INT_MAX
        );

        self::assertSame(PHP_INT_MAX, $cost->getNano());
        self::assertSame(
            PHP_INT_MAX,
            $this->cost()->reservation($this->quote(1, 999999999, PriceSource::Manual), PHP_INT_MAX, PHP_INT_MAX)
        );
    }

    public function testAReservationIsTheEstimatedInputAndTheWholeOutputCapAtThePrice(): void
    {
        self::assertSame(
            300 * self::IN + 400 * self::OUT,
            $this->cost()->reservation($this->quote(self::IN, self::OUT, PriceSource::Manual), 300, 400)
        );
    }

    public function testAFreeModelReservesNothing(): void
    {
        self::assertSame(0, $this->cost()->reservation($this->quote(0, 0, PriceSource::Catalogue), 300, 400));
    }

    private function cost(): CallCost
    {
        return new CallCost(new CostFactory());
    }

    private function quote(int $in, int $out, PriceSource $source): PriceQuoteInterface
    {
        return (new PriceQuoteFactory())->create((new ModelPriceFactory())->create($in, $out), $source);
    }
}
