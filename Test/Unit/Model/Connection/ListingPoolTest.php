<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionProbe;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelListing;
use PHPUnit\Framework\TestCase;

/**
 * Listings are found by protocol code; a bad item fails when the pool is built
 */
class ListingPoolTest extends TestCase
{
    use AssertsRefusal;

    public function testAListingIsFoundByItsProtocolAndAnotherProtocolHasNone(): void
    {
        $listing = new ModelListing();
        $pool = new ListingPool(['test_protocol' => $listing]);

        self::assertSame($listing, $pool->get('test_protocol'));
        self::assertNull($pool->get('other_protocol'));
        self::assertNull((new ListingPool())->get('test_protocol'));
    }

    public function testAnItemNamedOutsideTheProtocolGrammarIsRefused(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_PROTOCOL,
            static fn () => new ListingPool(['Test Protocol' => new ModelListing()])
        );
    }

    public function testAnItemThatIsNotAListingIsRefused(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn () => new ListingPool(['test_protocol' => new ConnectionProbe()])
        );
    }
}
