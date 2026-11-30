<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Money;

use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPriceFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\PriceQuoteFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\SpendTicketFactory;
use PHPUnit\Framework\TestCase;

/**
 * Only a priced call held to a budget reserves or is refused, and never both
 */
class SpendTicketTest extends TestCase
{
    use AssertsRefusal;

    public function testAReservedTicketKeepsWhatItIsGiven(): void
    {
        $quote = (new PriceQuoteFactory())->create((new ModelPriceFactory())->create(1, 2), PriceSource::Manual);
        $ticket = (new SpendTicketFactory())->create('2026-11', 15, AtLimitPolicy::Pause, true, 500, $quote, 7);

        self::assertSame('2026-11', $ticket->getMonth());
        self::assertSame(15, $ticket->getEstimatedInputTokens());
        self::assertSame(500, $ticket->getBudgetNano());
        self::assertSame($quote, $ticket->getQuote());
        self::assertSame(7, $ticket->getReservationId());
        self::assertFalse($ticket->isRefused());
        self::assertTrue($ticket->warnsAt80());
    }

    public function testAnUnpricedTicketCannotReserveOrBeRefused(): void
    {
        $tickets = new SpendTicketFactory();

        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $tickets->create('2026-11', 15, AtLimitPolicy::Pause, true, 500, null, 7)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $tickets->create('2026-11', 15, AtLimitPolicy::Pause, true, 500, null, null, true)
        );
    }

    public function testATicketWithoutABudgetCannotReserveAndARefusedOneHoldsNoReservation(): void
    {
        $tickets = new SpendTicketFactory();
        $quote = (new PriceQuoteFactory())->create((new ModelPriceFactory())->create(1, 2), PriceSource::Catalogue);

        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $tickets->create('2026-11', 15, AtLimitPolicy::Pause, true, null, $quote, 7)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $tickets->create('2026-11', 15, AtLimitPolicy::Pause, true, 500, $quote, 7, true)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_AMOUNT,
            static fn () => $tickets->create('2026-11', -1, AtLimitPolicy::Pause, true)
        );
    }
}
