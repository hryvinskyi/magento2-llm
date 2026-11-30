<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Transport\HttpExchange;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\HttpExchangeFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An exchange is delivered with an HTTP status, or failed with nothing of an answer
 */
class HttpExchangeTest extends TestCase
{
    use AssertsRefusal;

    public function testADeliveredExchangeKeepsTheKeptHeadersOnly(): void
    {
        $exchange = (new HttpExchangeFactory())->delivered(
            429,
            '{"error":"slow down"}',
            ['Content-Type' => 'application/json', 'RETRY-AFTER' => '2', 'Set-Cookie' => 'a=b'],
            2,
            'HTTP 429'
        );

        self::assertTrue($exchange->isDelivered());
        self::assertNull($exchange->getFailure());
        self::assertSame(429, $exchange->getStatus());
        self::assertSame('{"error":"slow down"}', $exchange->getBody());
        self::assertSame('application/json', $exchange->getHeader('content-type'));
        self::assertSame('2', $exchange->getHeader('Retry-After'));
        self::assertNull($exchange->getHeader('set-cookie'));
        self::assertSame(2, $exchange->getAttempts());
        self::assertSame('HTTP 429', $exchange->getDetail());
    }

    public function testAFailedExchangeCarriesNothingOfAnAnswer(): void
    {
        $exchange = (new HttpExchangeFactory())->failed(TransportFailure::Timeout, 1, 'Timeout was reached');

        self::assertFalse($exchange->isDelivered());
        self::assertSame(TransportFailure::Timeout, $exchange->getFailure());
        self::assertSame(0, $exchange->getStatus());
        self::assertSame('', $exchange->getBody());
        self::assertNull($exchange->getHeader('content-type'));
        self::assertSame(1, $exchange->getAttempts());
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('invalid')]
    public function testAnExchangeOutsideTheRulesIsRefused(
        int $status,
        string $body,
        array $headers,
        int $attempts,
        ?TransportFailure $failure
    ): void {
        self::assertRequestRefused(
            InvalidRequestException::REASON_EXCHANGE,
            static fn () => new HttpExchange($status, $body, $headers, $attempts, '', $failure)
        );
    }

    /**
     * @return array<string, array{0: int, 1: string, 2: array<string, string>, 3: int, 4: TransportFailure|null}>
     */
    public static function invalid(): array
    {
        return [
            'three attempts' => [200, '', [], 3, null],
            'negative attempts' => [0, '', [], -1, TransportFailure::Connect],
            'delivered without an attempt' => [200, '', [], 0, null],
            'delivered without a status' => [0, '', [], 1, null],
            'delivered with a status over 599' => [600, '', [], 1, null],
            'failed with a status' => [503, '', [], 1, TransportFailure::Protocol],
            'failed with a body' => [0, 'partial', [], 1, TransportFailure::TooLarge],
            'failed with a header' => [0, '', ['content-type' => 'text/plain'], 1, TransportFailure::TooLarge],
            'a refused address that was sent' => [0, '', [], 1, TransportFailure::RefusedAddress],
        ];
    }
}
