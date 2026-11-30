<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Protocol;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Protocol\ExchangeEndings;
use Hryvinskyi\Llm\Model\Transport\HttpExchange;
use Hryvinskyi\Llm\Test\Unit\Fake\ExchangeEndingFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every row of the table from an exchange to how it ends a call
 */
class ExchangeEndingsTest extends TestCase
{
    #[DataProvider('failures')]
    public function testATransportFailureEndsTheCallWithItsOwnValueAsTheReason(
        TransportFailure $failure,
        Outcome $outcome
    ): void {
        $attempts = $failure === TransportFailure::RefusedAddress ? 0 : 1;

        $ending = $this->endings()->endingOf(new HttpExchange(0, '', [], $attempts, $failure->value, $failure));

        self::assertInstanceOf(ExchangeEndingInterface::class, $ending);
        self::assertSame($outcome, $ending->getOutcome());
        self::assertSame($failure->value, $ending->getReason());
    }

    /**
     * @return array<string, array{0: TransportFailure, 1: Outcome}>
     */
    public static function failures(): array
    {
        return [
            'timeout' => [TransportFailure::Timeout, Outcome::TimedOut],
            'connect' => [TransportFailure::Connect, Outcome::Failed],
            'refused address' => [TransportFailure::RefusedAddress, Outcome::Failed],
            'too large' => [TransportFailure::TooLarge, Outcome::Failed],
            'protocol' => [TransportFailure::Protocol, Outcome::Failed],
        ];
    }

    public function testEveryTransportFailureHasARow(): void
    {
        self::assertCount(count(TransportFailure::cases()), self::failures());
    }

    #[DataProvider('statuses')]
    public function testAStatusOtherThan200EndsTheCallAsFailed(int $status, string $reason): void
    {
        $ending = $this->endings()->endingOf($this->delivered($status, '{"error":"sk-echoed-by-the-endpoint"}'));

        self::assertInstanceOf(ExchangeEndingInterface::class, $ending);
        self::assertSame(Outcome::Failed, $ending->getOutcome());
        self::assertSame($reason, $ending->getReason());
    }

    /**
     * @return array<string, array{0: int, 1: string}>
     */
    public static function statuses(): array
    {
        return [
            'status 401' => [401, 'unauthorized'],
            'status 403' => [403, 'unauthorized'],
            '429 after its retry' => [429, 'rate_limited'],
            'status 400' => [400, 'rejected'],
            'status 402' => [402, 'rejected'],
            'status 404' => [404, 'rejected'],
            'status 409' => [409, 'rejected'],
            'status 413' => [413, 'rejected'],
            'status 422' => [422, 'rejected'],
            'status 499' => [499, 'rejected'],
            'status 500' => [500, 'server_error'],
            'status 502' => [502, 'server_error'],
            'status 503' => [503, 'server_error'],
            'status 504' => [504, 'server_error'],
            'status 529' => [529, 'server_error'],
            'status 599' => [599, 'server_error'],
            'status 301' => [301, 'server_error'],
            'status 304' => [304, 'server_error'],
            'status 201' => [201, 'server_error'],
            'status 204' => [204, 'server_error'],
            'status 299' => [299, 'server_error'],
            'status 101' => [101, 'server_error'],
        ];
    }

    public function testA200HoldsAnAnswerToRead(): void
    {
        self::assertNull($this->endings()->endingOf($this->delivered(200, '')));
        self::assertNull($this->endings()->endingOf($this->delivered(200, '<html>not the answer</html>')));
    }

    /**
     * @return ExchangeEndings
     */
    private function endings(): ExchangeEndings
    {
        return new ExchangeEndings(new ExchangeEndingFactory());
    }

    /**
     * @param int $status
     * @param string $body
     * @return HttpExchange
     */
    private function delivered(int $status, string $body): HttpExchange
    {
        return new HttpExchange($status, $body, ['content-type' => 'application/json'], 1, 'status ' . $status);
    }
}
