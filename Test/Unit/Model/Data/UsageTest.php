<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\TestCase;

class UsageTest extends TestCase
{
    use AssertsRefusal;

    public function testItKeepsEveryCount(): void
    {
        $usage = (new UsageFactory())->create(120, 30, 3);

        self::assertSame(120, $usage->getInputTokens());
        self::assertSame(30, $usage->getOutputTokens());
        self::assertSame(3, $usage->getRequests());
    }

    public function testOneRequestIsTheDefault(): void
    {
        self::assertSame(1, (new UsageFactory())->create(120, 30)->getRequests());
    }

    public function testZeroIsACount(): void
    {
        $usage = (new UsageFactory())->create(0, 0, 0);

        self::assertSame(0, $usage->getInputTokens() + $usage->getOutputTokens() + $usage->getRequests());
    }

    public function testANegativeCountIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_USAGE,
            static fn () => (new UsageFactory())->create(-1, 0)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_USAGE,
            static fn () => (new UsageFactory())->create(0, -1)
        );
        self::assertRequestRefused(
            InvalidRequestException::REASON_USAGE,
            static fn () => (new UsageFactory())->create(0, 0, -1)
        );
    }
}
