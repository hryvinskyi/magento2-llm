<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Maker\FailureLog;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Hryvinskyi\Llm\Model\Transport\Redactor;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use PHPUnit\Framework\TestCase;

/**
 * A caught failure in the log: critical, and without any credential
 */
class FailureLogTest extends TestCase
{
    private const CONNECTION_KEY = 'sk-test-credential-a1b2';
    private const STORED_KEY = 'sk-test-credential-c3d4';

    public function testTheMessageLosesTheConnectionsAndEveryStoredCredential(): void
    {
        $logger = new Logger();
        $settings = (new ProviderSettings())->set('test_provider', self::STORED_KEY);

        (new FailureLog($logger, new Redactor(), self::credentials($settings)))->log(
            'A call failed.',
            'test_feature',
            new \RuntimeException(sprintf('Sent %s, stored %s.', self::CONNECTION_KEY, rawurlencode(self::STORED_KEY))),
            self::connection()
        );

        self::assertCount(1, $logger->lines);
        $line = $logger->lines[0];
        self::assertStringStartsWith('critical A call failed.', $line);
        self::assertStringContainsString('"feature":"test_feature"', $line);
        self::assertStringContainsString('"provider":"test_provider"', $line);
        self::assertStringContainsString('"exception_class":"RuntimeException"', $line);
        self::assertStringContainsString('Sent [redacted], stored [redacted].', $line);
        self::assertStringNotContainsString(self::CONNECTION_KEY, $line);
        self::assertStringNotContainsString('a1b2', $line);
        self::assertStringNotContainsString('c3d4', $line);
    }

    public function testWithoutTheStoredCredentialsTheMessageIsLeftOut(): void
    {
        $logger = new Logger();
        $unreadable = new class implements ProviderSettingsInterface {
            public function credential(string $providerCode): string
            {
                throw new \RuntimeException('The key cannot be decrypted.');
            }

            public function hasCredential(string $providerCode): bool
            {
                return true;
            }

            public function endpoint(string $providerCode): string
            {
                return '';
            }

            public function model(string $providerCode): string
            {
                return '';
            }

            public function boundOrigin(string $providerCode): string
            {
                return '';
            }

            public function tierModel(string $providerCode, ModelTier $tier): string
            {
                return '';
            }

            /**
             * @return array<mixed>
             */
            public function manualPriceRows(string $providerCode): array
            {
                return [];
            }
        };

        (new FailureLog($logger, new Redactor(), self::credentials($unreadable)))->log(
            'A call failed.',
            'test_feature',
            new \RuntimeException('Stored key sk-test-credential-e5f6 refused.')
        );

        self::assertCount(1, $logger->lines);
        self::assertStringContainsString('"exception_message":""', $logger->lines[0]);
        self::assertStringNotContainsString('e5f6', $logger->lines[0]);
        self::assertStringContainsString('"provider":""', $logger->lines[0]);
    }

    private static function credentials(ProviderSettingsInterface $settings): StoredCredentials
    {
        return new StoredCredentials(
            new ProviderRegistry(new ProviderFactory(), [
                'test_provider' => [
                    'label' => 'Test provider',
                    'protocol' => 'test_protocol',
                    'abilities' => ['writing'],
                    'default_endpoint' => 'https://llm.test.example',
                    'default_model' => 'test-model',
                ],
            ]),
            $settings
        );
    }

    private static function connection(): Connection
    {
        return new Connection(
            (new ProviderFactory())->create(
                'test_provider',
                'Test provider',
                'test_protocol',
                [Ability::Writing],
                'https://llm.test.example',
                'test-model',
                true,
                false
            ),
            'https://llm.test.example',
            'test-model',
            self::CONNECTION_KEY
        );
    }
}
