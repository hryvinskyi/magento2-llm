<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Protocol;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;
use Hryvinskyi\Llm\Model\Protocol\ProtocolPool;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\TestCase;

class ProtocolPoolTest extends TestCase
{
    use AssertsRefusal;

    public function testItFindsTheAdapterOfEachAbilityByProtocol(): void
    {
        $decision = $this->createStub(DecisionProtocolInterface::class);
        $writing = $this->createStub(WritingProtocolInterface::class);

        $pool = new ProtocolPool(['example_protocol' => $decision], ['example_protocol' => $writing]);

        self::assertSame($decision, $pool->decision('example_protocol'));
        self::assertSame($writing, $pool->writing('example_protocol'));
    }

    public function testAProtocolWithoutAnAdapterForAnAbilityHasNone(): void
    {
        $pool = new ProtocolPool(['decides_only' => $this->createStub(DecisionProtocolInterface::class)]);

        self::assertNull($pool->writing('decides_only'));
        self::assertNull($pool->decision('missing'));
        self::assertNull((new ProtocolPool())->writing('missing'));
    }

    public function testAnItemOfTheWrongAbilityIsRefused(): void
    {
        $writing = $this->createStub(WritingProtocolInterface::class);
        $decision = $this->createStub(DecisionProtocolInterface::class);

        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn () => new ProtocolPool(['example_protocol' => $writing])
        );
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn () => new ProtocolPool([], ['example_protocol' => $decision])
        );
    }

    public function testAnItemNameOutsideTheProtocolGrammarIsRefused(): void
    {
        $decision = $this->createStub(DecisionProtocolInterface::class);

        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_PROTOCOL,
            static fn () => new ProtocolPool(['Example Protocol' => $decision])
        );
    }
}
