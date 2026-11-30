<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Connection\ProbePool;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionProbe;
use PHPUnit\Framework\TestCase;

/**
 * Probes are found by protocol code; a bad declaration fails when the pool is built
 */
class ProbePoolTest extends TestCase
{
    use AssertsRefusal;

    public function testAProbeIsFoundByItsProtocolCode(): void
    {
        $probe = new ConnectionProbe();
        $pool = new ProbePool(['test_protocol' => $probe]);

        self::assertSame($probe, $pool->get('test_protocol'));
        self::assertNull($pool->get('other_protocol'));
        self::assertNull((new ProbePool())->get('test_protocol'));
    }

    public function testAnItemNameOutsideTheProtocolCodeGrammarIsRefused(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_PROTOCOL,
            static fn () => new ProbePool(['Test-Protocol' => new ConnectionProbe()])
        );
    }

    public function testAnItemThatIsNotAProbeIsRefused(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn () => new ProbePool(['test_protocol' => new \stdClass()])
        );
    }
}
