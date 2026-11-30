<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\ModelPage;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ModelPageFactory;
use PHPUnit\Framework\TestCase;

/**
 * A page keeps the string ids it was given, in order, and an unreadable page names nothing
 */
class ModelPageTest extends TestCase
{
    use AssertsRefusal;

    public function testOnlyStringIdsAreKeptInTheirOrder(): void
    {
        $page = (new ModelPageFactory())->create(['b' => 'model-b', 'a' => 'model-a', 7, null, ['x'], ''], 'next');

        self::assertSame(['model-b', 'model-a', ''], $page->getModels());
        self::assertSame('next', $page->getNextCursor());
        self::assertTrue($page->isReadable());
    }

    public function testAnUnreadablePageNamesNothing(): void
    {
        $page = (new ModelPageFactory())->unreadable();

        self::assertFalse($page->isReadable());
        self::assertSame([], $page->getModels());
        self::assertSame('', $page->getNextCursor());
    }

    public function testAnUnreadablePageWithIdsIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_EXCHANGE,
            static fn () => new ModelPage(['model-a'], '', false)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_EXCHANGE,
            static fn () => new ModelPage([], 'next', false)
        );
    }
}
