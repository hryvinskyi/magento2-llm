<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Protocol;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;
use Hryvinskyi\Llm\Model\Protocol\ConversationProtocolPool;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\TestCase;

class ConversationProtocolPoolTest extends TestCase
{
    use AssertsRefusal;

    public function testLookupFindsARegisteredConversationAdapterAndAllowsAnAbsentProtocol(): void
    {
        $adapter = $this->createStub(ConversationProtocolInterface::class);
        $pool = new ConversationProtocolPool(['sample_protocol' => $adapter]);

        self::assertSame($adapter, $pool->conversation('sample_protocol'));
        self::assertNull($pool->conversation('no_conversation'));
    }

    public function testWritingAdaptersCannotBeRegisteredAsConversationAdapters(): void
    {
        $adapter = $this->createStub(WritingProtocolInterface::class);
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn () => new ConversationProtocolPool(['sample_protocol' => $adapter])
        );
    }

    public function testADeclarationMustUseAValidProtocolCode(): void
    {
        $adapter = $this->createStub(ConversationProtocolInterface::class);
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_PROTOCOL,
            static fn () => new ConversationProtocolPool(['Invalid Code' => $adapter])
        );
    }
}
