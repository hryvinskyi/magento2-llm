<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Magento\Framework\Serialize\Serializer\Serialize;
use PHPUnit\Framework\TestCase;

/**
 * A connection keeps its credential out of everything that can print or store it
 */
class ConnectionTest extends TestCase
{
    use AssertsRefusal;

    private const CREDENTIAL = 'secret-value-9';

    /**
     * @var ConnectionFactory
     */
    private ConnectionFactory $connections;
    /**
     * @var ProviderInterface
     */
    private ProviderInterface $provider;

    protected function setUp(): void
    {
        $this->connections = new ConnectionFactory();
        $this->provider = $this->provider(true);
    }

    public function testItHandsTheCredentialToTheProtocol(): void
    {
        $connection = $this->connection();

        self::assertSame($this->provider, $connection->getProvider());
        self::assertSame('https://api.example.com/v1', $connection->getEndpoint());
        self::assertSame('sample-model-1', $connection->getModel());
        self::assertSame(self::CREDENTIAL, $connection->getCredential());
    }

    public function testVarDumpLeavesTheCredentialOut(): void
    {
        $connection = $this->connection();

        ob_start();
        var_dump($connection);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString(self::CREDENTIAL, $dump);
        self::assertStringContainsString('credentialSet', $dump);
    }

    public function testPrintRLeavesTheCredentialOut(): void
    {
        self::assertStringNotContainsString(self::CREDENTIAL, print_r($this->connection(), true));
    }

    public function testVarExportLeavesTheCredentialOut(): void
    {
        self::assertStringNotContainsString(self::CREDENTIAL, var_export($this->connection(), true));
    }

    public function testJsonEncodingLeavesTheCredentialOut(): void
    {
        self::assertStringNotContainsString(self::CREDENTIAL, (string) json_encode($this->connection()));
    }

    public function testSerializingAnythingThatHoldsAConnectionThrows(): void
    {
        $connection = $this->connection();

        $this->expectException(\LogicException::class);

        (new Serialize())->serialize(['connection' => $connection]);
    }

    public function testAConnectionRefusesToBeRestoredFromStoredData(): void
    {
        $connection = new Connection($this->provider, 'https://api.example.com', '', self::CREDENTIAL);

        $this->expectException(\LogicException::class);

        $connection->__unserialize(['credential' => 'forged']);
    }

    public function testAnExceptionFromAMethodThatReceivedTheCredentialDoesNotCarryIt(): void
    {
        $previous = ini_set('zend.exception_ignore_args', '0');
        try {
            $exception = self::assertRequestRefused(
                InvalidRequestException::REASON_ENDPOINT,
                fn () => $this->connections->create($this->provider, '', 'sample-model-1', self::CREDENTIAL)
            );
        } finally {
            ini_set('zend.exception_ignore_args', $previous === false ? '1' : $previous);
        }

        self::assertStringNotContainsString(self::CREDENTIAL, $exception->getTraceAsString());
        self::assertStringNotContainsString(self::CREDENTIAL, $exception->getMessage());
        self::assertStringContainsString('SensitiveParameterValue', $exception->getTraceAsString());
    }

    public function testAProviderThatRequiresACredentialGetsOne(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_CREDENTIAL,
            fn () => $this->connections->create($this->provider, 'https://api.example.com', '', '')
        );
    }

    public function testAProviderThatNeedsNoCredentialMayHaveNone(): void
    {
        $connection = $this->connections->create($this->provider(false), 'http://localhost:11434', '', '');

        self::assertSame('', $connection->getCredential());
    }

    public function testAConnectionCarriesItsTimeoutAndNoneMeansTheTransportsDefault(): void
    {
        $timed = $this->connections->create($this->provider, 'https://api.example.com', '', 'k', 60);
        $untimed = $this->connections->create($this->provider, 'https://api.example.com', '', 'k');

        self::assertSame(60, $timed->getTimeoutSeconds());
        self::assertSame(0, $untimed->getTimeoutSeconds());
        self::assertSame(120, $this->connections->create($this->provider, 'https://a.example', '', 'k', 120)
            ->getTimeoutSeconds());
    }

    public function testATimeoutOutsideTheRangeIsRefused(): void
    {
        foreach ([-1, 121] as $seconds) {
            self::assertRequestRefused(
                InvalidRequestException::REASON_TIMEOUT,
                fn () => $this->connections->create($this->provider, 'https://api.example.com', '', 'k', $seconds)
            );
        }
    }

    public function testAModelNameOutsideTheGrammarIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_MODEL,
            fn () => $this->connections->create($this->provider, 'https://api.example.com', 'a model', 'k')
        );
    }

    private function connection(): ConnectionInterface
    {
        return $this->connections->create(
            $this->provider,
            'https://api.example.com/v1',
            'sample-model-1',
            self::CREDENTIAL
        );
    }

    private function provider(bool $requiresCredential): ProviderInterface
    {
        return (new ProviderFactory())->create(
            'example_provider',
            'Example provider',
            'example_protocol',
            [Ability::Writing],
            'https://api.example.com/v1',
            'sample-model-1',
            $requiresCredential,
            false
        );
    }
}
