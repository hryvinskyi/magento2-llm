<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Connection\ConnectionTestResult;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only an ok test is successful, a refusal comes only with a reason about the settings, and a model list only with
 * an ok test, holding model names only
 */
class ConnectionTestResultTest extends TestCase
{
    use AssertsRefusal;

    public function testOnlyOkIsSuccessful(): void
    {
        foreach (ConnectionTestReason::cases() as $reason) {
            self::assertSame($reason === ConnectionTestReason::Ok, (new ConnectionTestResult($reason))->isSuccessful());
        }
    }

    public function testARefusalComesWithNotConfiguredOrCredentialRequired(): void
    {
        $notConfigured = new ConnectionTestResult(
            ConnectionTestReason::NotConfigured,
            refusal: ConnectionRefusal::NoModel
        );
        $required = new ConnectionTestResult(
            ConnectionTestReason::CredentialRequired,
            refusal: ConnectionRefusal::OriginMismatch
        );

        self::assertSame(ConnectionRefusal::NoModel, $notConfigured->getRefusal());
        self::assertSame(ConnectionRefusal::OriginMismatch, $required->getRefusal());
    }

    public function testARefusalWithAnyOtherReasonIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_OUTCOME,
            static fn () => new ConnectionTestResult(ConnectionTestReason::Ok, refusal: ConnectionRefusal::NoCredential)
        );
    }

    public function testAListedResultKeepsItsModelsInOrderAndItsOrigin(): void
    {
        $result = new ConnectionTestResult(
            ConnectionTestReason::Ok,
            ['model-b', 'model-a'],
            true,
            'https://api.example.com'
        );

        self::assertTrue($result->isListed());
        self::assertSame(['model-b', 'model-a'], $result->getModels());
        self::assertSame('https://api.example.com', $result->getOrigin());
    }

    public function testAnEmptyListIsStillListed(): void
    {
        $result = new ConnectionTestResult(ConnectionTestReason::Ok, [], true, 'https://api.example.com:8443');

        self::assertTrue($result->isListed());
        self::assertSame([], $result->getModels());
    }

    public function testAResultWithoutAListHasNoModelsAndMayHaveNoOrigin(): void
    {
        $result = new ConnectionTestResult(ConnectionTestReason::Timeout);

        self::assertFalse($result->isListed());
        self::assertSame([], $result->getModels());
        self::assertSame('', $result->getOrigin());
    }

    /**
     * @param \Closure(): ConnectionTestResult $build
     */
    #[DataProvider('brokenResults')]
    public function testAResultThatBreaksARuleIsRefused(\Closure $build): void
    {
        self::assertRequestRefused(InvalidRequestException::REASON_OUTCOME, $build);
    }

    /**
     * @return array<string, array{0: \Closure(): ConnectionTestResult}>
     */
    public static function brokenResults(): array
    {
        $ok = ConnectionTestReason::Ok;

        return [
            'a list with another reason than ok' => [
                static fn () => new ConnectionTestResult(ConnectionTestReason::Unauthorized, [], true),
            ],
            'models without a list' => [static fn () => new ConnectionTestResult($ok, ['model-a'])],
            'an id that is not a model name' => [static fn () => new ConnectionTestResult($ok, ['a model'], true)],
            'an id that is not a string' => [static fn () => new ConnectionTestResult($ok, [42], true)],
            'an id twice' => [static fn () => new ConnectionTestResult($ok, ['model-a', 'model-a'], true)],
            'more ids than the most a result carries' => [
                static fn () => new ConnectionTestResult(
                    $ok,
                    array_map(
                        static fn (int $n): string => 'model-' . $n,
                        range(1, ConnectionTestResultInterface::MAX_MODELS + 1)
                    ),
                    true
                ),
            ],
            'an origin with a path' => [
                static fn () => new ConnectionTestResult($ok, [], true, 'https://api.example.com/v1'),
            ],
            'an origin with a line break' => [
                static fn () => new ConnectionTestResult($ok, [], true, "https://api.example.com\n"),
            ],
        ];
    }
}
