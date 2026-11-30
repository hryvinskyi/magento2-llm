<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Model\Wizard\ConnectionRequestReader;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSaverInterface;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SectionWriter;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SettingLocks;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A connection is checked whole and written in one section write at the default scope: the module switched on, the
 * provider as the default writing and decision provider, and the provider's fields that were sent. A key is never
 * written without the endpoint it is bound to; a request refused for any reason writes nothing
 *
 * @phpstan-import-type SaveRequest from ConnectionRequestReader
 */
class ConnectionSaverTest extends TestCase
{
    use AssertsWizardRefusal;
    use BuildsTheConnection;

    private const COMPATIBLE_KEY = 'token-0123456789abcdef';

    protected function setUp(): void
    {
        $this->storeTheConnection();
    }

    public function testAKeyIsWrittenBesideTheEndpointTypedWithItInOneWrite(): void
    {
        $writer = new SectionWriter();

        $this->connectionSaver($writer)->save([
            'provider' => 'test_compatible',
            'endpoint' => ' https://new.test.example/v1/ ',
            'credential' => self::COMPATIBLE_KEY,
            'model' => 'compatible-small',
        ]);

        self::assertSame(
            [[
                'scope' => 'default',
                'section' => 'hryvinskyi_llm',
                'groups' => self::posted('test_compatible', [
                    'endpoint' => 'https://new.test.example/v1',
                    'credential' => self::COMPATIBLE_KEY,
                    'model' => 'compatible-small',
                ]),
            ]],
            $writer->writes
        );
    }

    public function testAKeySentWithoutAnEndpointIsBoundToTheStoredOne(): void
    {
        $writer = new SectionWriter();

        $this->connectionSaver($writer)->save(['provider' => 'test_compatible', 'credential' => self::COMPATIBLE_KEY]);

        self::assertSame(
            self::posted('test_compatible', [
                'endpoint' => 'https://models.test.example/v1',
                'credential' => self::COMPATIBLE_KEY,
            ]),
            $writer->writes[0]['groups'] ?? null
        );
    }

    public function testAKeyWithNoEndpointToBindToIsRefusedAndNothingIsWritten(): void
    {
        $this->providerSettings->set('test_compatible');
        $writer = new SectionWriter();

        self::assertWizardRefused(
            ConnectionSaverInterface::REASON_ENDPOINT_REQUIRED,
            fn () => $this->connectionSaver($writer)->save([
                'provider' => 'test_compatible',
                'credential' => self::COMPATIBLE_KEY,
            ])
        );
        self::assertSame([], $writer->writes);
    }

    public function testAProviderWithItsOwnEndpointTakesTheKeyAloneAndAnEmptyModelAsksForItsDefault(): void
    {
        $writer = new SectionWriter();

        $this->connectionSaver($writer)->save([
            'provider' => 'test_hosted',
            'credential' => 'tk-new-0123456789abcdef',
            'model' => ' ',
            'strongModel' => 'hosted-large',
        ]);

        self::assertSame(
            self::posted('test_hosted', [
                'credential' => 'tk-new-0123456789abcdef',
                'model' => '',
                'strong_model' => 'hosted-large',
            ]),
            $writer->writes[0]['groups'] ?? null
        );
    }

    public function testSwitchingProviderWithoutAKeyWritesTheChoiceAlone(): void
    {
        $writer = new SectionWriter();

        $this->connectionSaver($writer)->save(['provider' => 'test_hosted']);

        self::assertSame(self::posted('test_hosted', []), $writer->writes[0]['groups'] ?? null);
    }

    public function testPricesOfTheChosenModelAreMergedIntoTheStoredRowsAndWrittenInTheSameWrite(): void
    {
        $writer = new SectionWriter();

        $this->connectionSaver($writer)->save([
            'provider' => 'test_compatible',
            'credential' => self::COMPATIBLE_KEY,
            'model' => 'compatible-large',
            'strongModel' => 'compatible-small',
            'prices' => [
                'compatible-large' => ['in' => ' 1.25 ', 'out' => '5'],
                'compatible-small' => ['in' => '0.3', 'out' => '0.9'],
            ],
        ]);

        self::assertCount(1, $writer->writes);
        $fields = self::providerFields($writer, 'test_compatible');
        self::assertSame(
            [
                '_1' => ['model' => 'compatible-small', 'price_in' => '0.3', 'price_out' => '0.9'],
                '_' . substr(hash('sha256', 'compatible-large'), 0, 20) => [
                    'model' => 'compatible-large',
                    'price_in' => '1.25',
                    'price_out' => '5',
                ],
            ],
            $fields['manual_prices']['value'] ?? null
        );
        self::assertSame('compatible-large', $fields['model']['value'] ?? null);
        self::assertSame(self::COMPATIBLE_KEY, $fields['credential']['value'] ?? null);
    }

    public function testTwoEmptyPricesTakeTheModelsRowAway(): void
    {
        $writer = new SectionWriter();
        $this->providerSettings->set('test_compatible', '', 'https://models.test.example/v1', 'compatible-small');

        $this->connectionSaver($writer)->save([
            'provider' => 'test_compatible',
            'prices' => ['compatible-small' => ['in' => '', 'out' => ' ']],
        ]);

        self::assertSame([], self::providerFields($writer, 'test_compatible')['manual_prices']['value'] ?? null);
    }

    public function testAStrongerModelThatIsTheStoredDefaultIsRefused(): void
    {
        $writer = new SectionWriter();

        self::assertWizardRefused(
            ConnectionSaverInterface::REASON_SAME_MODELS,
            fn () => $this->connectionSaver($writer)->save([
                'provider' => 'test_hosted',
                'strongModel' => 'hosted-small',
            ])
        );
        self::assertSame([], $writer->writes);
    }

    /**
     * @param array<string, array{in: string, out: string}> $prices
     */
    #[DataProvider('refusedPrices')]
    public function testARefusedPriceWritesNothingOfTheConnection(string $reason, string $model, array $prices): void
    {
        $writer = new SectionWriter();

        self::assertWizardRefused(
            $reason,
            fn () => $this->connectionSaver($writer)->save([
                'provider' => 'test_hosted',
                'credential' => 'tk-new-0123456789abcdef',
                'model' => $model,
                'prices' => $prices,
            ])
        );
        self::assertSame([], $writer->writes);
    }

    /**
     * @return array<string, array{string, string, array<string, array{in: string, out: string}>}>
     */
    public static function refusedPrices(): array
    {
        $refused = ConnectionSaverInterface::REASON_PRICES;
        $preview = static fn (string $in, string $out): array => ['hosted-preview' => ['in' => $in, 'out' => $out]];

        return [
            'a model the catalogue prices' => [
                $refused,
                'hosted-small',
                ['hosted-small' => ['in' => '1', 'out' => '2']],
            ],
            'a model the catalogue prices under an alias' => [
                $refused,
                'hosted-large-20261101',
                ['hosted-large-20261101' => ['in' => '1', 'out' => '2']],
            ],
            'one of the two prices' => [$refused, 'hosted-preview', $preview('1', '')],
            'four decimals' => [$refused, 'hosted-preview', $preview('0.0001', '1')],
            'a comma' => [$refused, 'hosted-preview', $preview('1,5', '1')],
            'a negative price' => [$refused, 'hosted-preview', $preview('-1', '1')],
            'a price too high' => [$refused, 'hosted-preview', $preview('10000.001', '1')],
            'a model that is not chosen' => [
                $refused,
                'hosted-preview',
                ['hosted-other' => ['in' => '1', 'out' => '2']],
            ],
        ];
    }

    public function testPricesTheDeploymentFixesAreRefused(): void
    {
        $writer = new SectionWriter();
        $locks = new SettingLocks(['hryvinskyi_llm/provider_test_hosted/manual_prices' => null]);

        self::assertWizardRefused(
            ConnectionSaverInterface::REASON_PRICES_LOCKED,
            fn () => $this->connectionSaver($writer, $locks)->save([
                'provider' => 'test_hosted',
                'model' => 'hosted-preview',
                'prices' => ['hosted-preview' => ['in' => '1', 'out' => '2']],
            ])
        );
        self::assertSame([], $writer->writes);
    }

    public function testTheSameRequestSavedTwiceWritesTheSameRows(): void
    {
        $writer = new SectionWriter();
        $saver = $this->connectionSaver($writer);
        $request = [
            'provider' => 'test_compatible',
            'endpoint' => 'https://new.test.example/v1',
            'credential' => self::COMPATIBLE_KEY,
        ];

        $saver->save($request);
        $saver->save($request);

        self::assertCount(2, $writer->writes);
        self::assertSame($writer->writes[0], $writer->writes[1]);
    }

    /**
     * @param SaveRequest $request
     * @param array<string, string|null> $fixed
     */
    #[DataProvider('refusedSaves')]
    public function testARefusedSaveWritesNothing(string $reason, array $request, array $fixed = []): void
    {
        $writer = new SectionWriter();

        self::assertWizardRefused(
            $reason,
            fn () => $this->connectionSaver($writer, new SettingLocks($fixed))->save($request)
        );
        self::assertSame([], $writer->writes);
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string>, 2?: array<string, string|null>}>
     */
    public static function refusedSaves(): array
    {
        $compatible = 'hryvinskyi_llm/provider_test_compatible/';

        return [
            'a provider that only decides' => [
                ConnectionSaverInterface::REASON_NOT_WRITING,
                ['provider' => 'test_decider'],
            ],
            'a provider no module declares' => [
                ConnectionSaverInterface::REASON_NOT_WRITING,
                ['provider' => 'gone_provider'],
            ],
            'an empty key' => [
                ConnectionSaverInterface::REASON_CREDENTIAL,
                ['provider' => 'test_hosted', 'credential' => '   '],
            ],
            'an endpoint for a provider with its own' => [
                ConnectionSaverInterface::REASON_ENDPOINT_NOT_TAKEN,
                ['provider' => 'test_hosted', 'endpoint' => 'https://elsewhere.test.example'],
            ],
            'an endpoint that is no address' => [
                ConnectionSaverInterface::REASON_ENDPOINT,
                ['provider' => 'test_compatible', 'endpoint' => 'models.test.example'],
            ],
            'a model that is no model name' => [
                ConnectionSaverInterface::REASON_MODEL,
                ['provider' => 'test_hosted', 'model' => 'two words'],
            ],
            'a model that is the key' => [
                ConnectionSaverInterface::REASON_MODEL,
                [
                    'provider' => 'test_hosted',
                    'credential' => 'tk-0123456789abcdef',
                    'strongModel' => 'tk-0123456789abcdef',
                ],
            ],
            'a key the deployment fixes' => [
                ConnectionSaverInterface::REASON_CREDENTIAL_LOCKED,
                ['provider' => 'test_compatible', 'credential' => self::COMPATIBLE_KEY],
                [$compatible . 'credential' => null],
            ],
            'an endpoint the deployment fixes' => [
                ConnectionSaverInterface::REASON_ENDPOINT_LOCKED,
                ['provider' => 'test_compatible', 'endpoint' => 'https://new.test.example/v1'],
                [$compatible . 'endpoint' => 'https://fixed.test.example/v1'],
            ],
            'a model the deployment fixes' => [
                ConnectionSaverInterface::REASON_MODEL_LOCKED,
                ['provider' => 'test_compatible', 'model' => 'compatible-small'],
                [$compatible . 'model' => 'fixed-model'],
            ],
            'a switch the deployment fixes off' => [
                ConnectionSaverInterface::REASON_SETTING_LOCKED,
                ['provider' => 'test_hosted'],
                ['hryvinskyi_llm/general/enabled' => '0'],
            ],
            'a writing provider the deployment fixes to another' => [
                ConnectionSaverInterface::REASON_SETTING_LOCKED,
                ['provider' => 'test_hosted'],
                ['hryvinskyi_llm/writing/provider' => 'test_compatible'],
            ],
        ];
    }

    public function testAModuleSettingTheDeploymentFixesToTheValueWantedIsNoObstacle(): void
    {
        $writer = new SectionWriter();
        $locks = new SettingLocks([
            'hryvinskyi_llm/general/enabled' => '1',
            'hryvinskyi_llm/decision/provider' => 'test_hosted',
        ]);

        $this->connectionSaver($writer, $locks)->save(['provider' => 'test_hosted']);

        self::assertCount(1, $writer->writes);
    }

    public function testAFieldWhoseSaveRuleRefusesItsValueRefusesTheSaveWhole(): void
    {
        $refusal = new LocalizedException(new Phrase('The key does not belong to this address.'));
        $writer = new SectionWriter($refusal);

        $refused = self::assertWizardRefused(
            ConnectionSaverInterface::REASON_REFUSED,
            fn () => $this->connectionSaver($writer)->save([
                'provider' => 'test_compatible',
                'credential' => self::COMPATIBLE_KEY,
            ])
        );

        self::assertSame($refusal, $refused->getPrevious());
        self::assertStringNotContainsString(self::COMPATIBLE_KEY, $refused->getMessage());
    }

    /**
     * The fields the first write posts for a provider, each as `['value' => …]`
     *
     * @param SectionWriter $writer
     * @param string $code
     * @return array<string, array{value: mixed}>
     */
    private static function providerFields(SectionWriter $writer, string $code): array
    {
        $group = $writer->writes[0]['groups']['provider_' . $code] ?? null;
        self::assertIsArray($group);
        $fields = $group['fields'] ?? null;
        self::assertIsArray($fields);
        $read = [];
        foreach ($fields as $name => $field) {
            self::assertIsArray($field);
            $read[(string) $name] = ['value' => $field['value'] ?? null];
        }

        return $read;
    }

    /**
     * The groups a save of a provider posts: the switch, both default providers and the provider's fields
     *
     * @param string $code
     * @param array<string, string> $fields
     * @return array<string, mixed>
     */
    private static function posted(string $code, array $fields): array
    {
        $groups = [
            'general' => ['fields' => ['enabled' => ['value' => '1']]],
            'decision' => ['fields' => ['provider' => ['value' => $code]]],
            'writing' => ['fields' => ['provider' => ['value' => $code]]],
        ];
        if ($fields !== []) {
            $groups['provider_' . $code] = [
                'fields' => array_map(static fn (string $value): array => ['value' => $value], $fields),
            ];
        }

        return $groups;
    }
}
