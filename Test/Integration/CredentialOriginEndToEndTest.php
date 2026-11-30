<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\FeatureAvailabilityInterface;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Api\Protocol\FeatureSettingsInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * Through the real container: a key bound to one origin is not sent to an endpoint on another, and is sent again
 * once the endpoint is back on its origin.
 *
 * The key and its origin are given as configuration values in clear, as a deployment provides them (and as the
 * platform hands a stored key to a reader once a protocol module declares the credential's backend model).
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class CredentialOriginEndToEndTest extends TestCase
{
    use DeclaresTestProviders;

    private const KEY = 'sk-test-credential-e2e1';
    private const ENDPOINT = 'hryvinskyi_llm/provider_test_provider/endpoint';

    protected function setUp(): void
    {
        $this->declareTestProviders();
    }

    protected function tearDown(): void
    {
        $this->forgetTestProviders();
    }

    #[
        Config('hryvinskyi_llm/general/enabled', 1),
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::KEY),
        Config('hryvinskyi_llm/provider_test_provider/credential_origin', 'https://llm.test.example'),
        Config(self::ENDPOINT, 'https://other.test.example/v1'),
    ]
    public function testAKeyGoesOnlyToTheOriginItWasSavedFor(): void
    {
        $this->service(FeatureSettingRepositoryInterface::class)->save(
            $this->service(FeatureSettingFactoryInterface::class)->create('test_write', true)
        );

        $settings = $this->service(FeatureSettingsInterface::class)->forFeature('test_write');
        $status = $this->service(ProviderStatusInterface::class)->of('test_provider');

        self::assertTrue($settings->isEnabled());
        self::assertNull($settings->getConnection());
        self::assertSame(Outcome::NotConfigured, $this->service(FeatureAvailabilityInterface::class)->refusalFor(
            'test_write'
        ));
        self::assertSame(ConnectionRefusal::OriginMismatch, $status->getRefusal());
        self::assertTrue($status->isCredentialSet());
        self::assertSame('https://llm.test.example', $status->getBoundOrigin());
        self::assertSame('https://other.test.example', $status->getEndpointOrigin());

        $this->service(MutableScopeConfigInterface::class)->setValue(self::ENDPOINT, 'https://llm.test.example/v1');

        $connection = $this->service(FeatureSettingsInterface::class)->forFeature('test_write')->getConnection();

        self::assertNotNull($connection);
        self::assertSame(self::KEY, $connection->getCredential());
        self::assertSame('https://llm.test.example/v1', $connection->getEndpoint());
        self::assertSame('test-model', $connection->getModel());
        self::assertNull($this->service(FeatureAvailabilityInterface::class)->refusalFor('test_write'));
        self::assertTrue($this->service(ProviderStatusInterface::class)->of('test_provider')->isUsable());
    }
}
