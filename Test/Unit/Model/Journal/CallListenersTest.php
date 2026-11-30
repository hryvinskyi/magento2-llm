<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Journal;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\CallListener;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\HeardCalls;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\TestCase;

/**
 * Every listener hears of a call, in order, and one that throws stops nobody
 */
class CallListenersTest extends TestCase
{
    use AssertsRefusal;

    public function testEveryListenerIsTold(): void
    {
        $heard = new HeardCalls();
        $listeners = new CallListeners(new Logger(), [
            'first' => new CallListener('first', $heard),
            'second' => new CallListener('second', $heard),
        ]);

        $listeners->notify($this->call());

        self::assertSame(['first test_feature', 'second test_feature'], $heard->calls);
    }

    public function testAListenerThatThrowsDoesNotStopTheNextAndIsLogged(): void
    {
        $heard = new HeardCalls();
        $logger = new Logger();
        $listeners = new CallListeners($logger, [
            'failing' => new CallListener('failing', $heard, new \RuntimeException('The listener broke.')),
            'erroring' => new CallListener('erroring', $heard, new \Error('The listener broke harder.')),
            'last' => new CallListener('last', $heard),
        ]);

        $listeners->notify($this->call());

        self::assertSame(
            ['failing test_feature', 'erroring test_feature', 'last test_feature'],
            $heard->calls
        );
        self::assertCount(2, $logger->lines);
        self::assertStringContainsString('"failing"', $logger->lines[0]);
        self::assertStringContainsString('"erroring"', $logger->lines[1]);
    }

    public function testNoListenerIsNothingToTell(): void
    {
        $logger = new Logger();

        (new CallListeners($logger))->notify($this->call());

        self::assertSame([], $logger->lines);
    }

    public function testAnItemThatIsNoListenerFailsWhenThePoolIsBuilt(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_ADAPTER,
            static fn () => new CallListeners(new Logger(), ['not_a_listener' => new \stdClass()])
        );
    }

    private function call(): CallRecordInterface
    {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Decision,
            Outcome::Answered,
            (new UsageFactory())->create(1, 1),
            10,
            'test_provider'
        );
    }
}
