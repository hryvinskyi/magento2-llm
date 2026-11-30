<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Model\Wizard\ConnectionItem;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SettingLocks;
use PHPUnit\Framework\TestCase;

/**
 * The connection's slice is what the browser code is built against: the writing providers in their declared order,
 * where each provider's stored settings stand as facts, the stored connection and the links. A stored key is said to
 * be set and never shown; a field the deployment fixes is flagged
 */
class ConnectionSliceTest extends TestCase
{
    use BuildsTheConnection;

    protected function setUp(): void
    {
        $this->storeTheConnection();
    }

    public function testTheSliceIsTheOneTheBrowserCodeIsBuiltAgainst(): void
    {
        self::assertSame(self::contractSlice(), $this->connectionSlice()->build());
    }

    public function testTheItemAnswersTheSliceAsItsState(): void
    {
        $item = new ConnectionItem($this->connectionSlice());

        self::assertSame('connection', $item->getId());
        self::assertSame('Hryvinskyi_Llm::setup', $item->getAclResource());
        self::assertSame(
            ['save' => 'hryvinskyi_llm/wizard/saveConnection', 'test' => 'hryvinskyi_llm/wizard/test'],
            $item->getEndpoints()
        );
        self::assertSame(self::contractSlice(), $item->state());
    }

    public function testNoCharacterOfAStoredKeyLeavesTheStoreEvenWhenTheDeploymentFixesIt(): void
    {
        $credential = 'hryvinskyi_llm/provider_test_hosted/credential';
        $locks = new SettingLocks([$credential => self::storedKey()]);

        $slice = $this->connectionSlice($locks)->build();
        $printed = (string) json_encode($slice, JSON_THROW_ON_ERROR);

        self::assertTrue($slice['providers'][0]['stored']['credentialLocked']);
        self::assertTrue($slice['providers'][0]['stored']['credentialSet']);
        self::assertStringNotContainsString('stored-0123', $printed);
        self::assertStringNotContainsString('0123456789abcdef', $printed);
    }

    public function testAKeyOrEndpointTheDeploymentFixesIsFlaggedForItsProviderAlone(): void
    {
        $locks = new SettingLocks(['hryvinskyi_llm/provider_test_compatible/endpoint' => 'https://fixed.test.example']);

        $offers = $this->connectionSlice($locks)->build()['providers'];

        self::assertSame(
            [
                'test_hosted' => ['credentialLocked' => false, 'endpointLocked' => false],
                'test_compatible' => ['credentialLocked' => false, 'endpointLocked' => true],
            ],
            array_combine(
                array_column($offers, 'code'),
                array_map(
                    static fn (array $offer): array => [
                        'credentialLocked' => $offer['stored']['credentialLocked'],
                        'endpointLocked' => $offer['stored']['endpointLocked'],
                    ],
                    $offers
                )
            )
        );
        self::assertSame(
            [[
                'hryvinskyi_llm/provider_test_compatible/credential',
                'hryvinskyi_llm/provider_test_compatible/endpoint',
                'hryvinskyi_llm/provider_test_hosted/credential',
                'hryvinskyi_llm/provider_test_hosted/endpoint',
            ]],
            $locks->asked
        );
    }

    public function testProvidersOfTheSameOrderAreOfferedByName(): void
    {
        $slice = $this->connectionSlice(providers: self::connectionProviders(10, 10))->build();

        self::assertSame(['test_compatible', 'test_hosted'], array_column($slice['providers'], 'code'));
    }

    public function testADecisionProviderThatAlsoWritesIsNotRepeated(): void
    {
        $this->moduleSettings = new ModuleSettings(true, ['writing' => 'test_hosted', 'decision' => 'test_hosted']);

        $current = $this->connectionSlice()->build()['current'];

        self::assertNull($current['decisionProvider']);
        self::assertTrue($current['enabled']);
    }

    public function testAStoredProviderNoModuleDeclaresAnyMoreIsNamedByItsCode(): void
    {
        $this->moduleSettings = new ModuleSettings(false, ['writing' => 'gone_provider', 'decision' => '']);

        $current = $this->connectionSlice()->build()['current'];

        self::assertSame(['code' => 'gone_provider', 'label' => 'gone_provider'], $current['provider']);
        self::assertNull($current['decisionProvider']);
    }

    public function testNothingStoredIsNoConnection(): void
    {
        $this->moduleSettings = new ModuleSettings(false, []);

        self::assertSame(
            [
                'provider' => null,
                'endpoint' => '',
                'model' => '',
                'strongModel' => '',
                'decisionProvider' => null,
                'enabled' => false,
            ],
            $this->connectionSlice()->build()['current']
        );
    }

    public function testWithoutAFeatureToTryThereIsNoTryLink(): void
    {
        $links = $this->connectionSlice(tryable: false)->build()['links'];

        self::assertNull($links['tryIt']);
        self::assertSame('https://admin.test/admin/hryvinskyi_llm/usage/index/key/0a1b2c/', $links['usage']);
    }
}
