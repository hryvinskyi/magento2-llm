<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Settings;

use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use PHPUnit\Framework\TestCase;

/**
 * The redactor learns every credential stored for a declared provider, and nothing else
 */
class StoredCredentialsTest extends TestCase
{
    use DeclaresTestProviders;

    public function testEveryStoredCredentialOfADeclaredProviderIsListed(): void
    {
        $settings = (new ProviderSettings())
            ->set('test_decider', 'sk-test-credential-aaaa')
            ->set('test_writer')
            ->set('test_both', 'sk-test-credential-bbbb')
            ->set('test_removed', 'sk-test-credential-cccc');

        $credentials = (new StoredCredentials(self::testProviders(), $settings))->all();

        self::assertSame(['sk-test-credential-aaaa', 'sk-test-credential-bbbb'], $credentials);
    }

    public function testNoCredentialIsNoSecret(): void
    {
        self::assertSame([], (new StoredCredentials(self::testProviders(), new ProviderSettings()))->all());
    }
}
