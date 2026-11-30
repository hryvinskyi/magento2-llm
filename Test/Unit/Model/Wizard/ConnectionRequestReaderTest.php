<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Model\Wizard\ConnectionRequestReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The connection endpoints read a provider code and optional text fields; a field left out or sent as null is not
 * given, and anything else of another type is refused with the field's reason
 */
class ConnectionRequestReaderTest extends TestCase
{
    use AssertsWizardRefusal;

    public function testATestReadsTheTypedEndpointAndKeyAndLeavesOutTheStoredOnes(): void
    {
        $reader = new ConnectionRequestReader();

        self::assertSame(
            ['provider' => 'test_compatible', 'endpoint' => 'https://models.test.example/v1', 'credential' => 'tk-1'],
            $reader->forTest([
                'provider' => 'test_compatible',
                'endpoint' => 'https://models.test.example/v1',
                'credential' => 'tk-1',
                'model' => 'ignored',
            ])
        );
        self::assertSame(
            ['provider' => 'test_hosted', 'endpoint' => '', 'credential' => ''],
            $reader->forTest(['provider' => 'test_hosted', 'endpoint' => null])
        );
    }

    public function testASaveKeepsTheFieldsGivenAndNoOther(): void
    {
        $reader = new ConnectionRequestReader();

        self::assertSame(
            ['provider' => 'test_hosted', 'credential' => 'tk-1', 'model' => '', 'strongModel' => 'hosted-large'],
            $reader->forSave([
                'provider' => 'test_hosted',
                'endpoint' => null,
                'credential' => 'tk-1',
                'model' => '',
                'strongModel' => 'hosted-large',
                'manualPrices' => 'not read yet',
            ])
        );
        self::assertSame(['provider' => 'test_hosted'], $reader->forSave(['provider' => 'test_hosted']));
    }

    public function testASaveReadsThePricesByModelIdAndAModelIdOfDigitsAsText(): void
    {
        $reader = new ConnectionRequestReader();

        self::assertSame(
            [
                'provider' => 'test_compatible',
                'prices' => ['compatible-small' => ['in' => '1.25', 'out' => '5'], '42' => ['in' => '', 'out' => '']],
            ],
            $reader->forSave([
                'provider' => 'test_compatible',
                'prices' => ['compatible-small' => ['in' => '1.25', 'out' => '5'], 42 => ['in' => '', 'out' => '']],
            ])
        );
    }

    /**
     * @param array<mixed> $body
     */
    #[DataProvider('refusedBodies')]
    public function testABodyOfTheWrongShapeIsRefusedWithTheFieldsReason(string $reason, array $body): void
    {
        $reader = new ConnectionRequestReader();

        self::assertWizardRefused($reason, static fn () => $reader->forSave($body));
        if (!isset($body['model']) && !isset($body['strongModel']) && !isset($body['prices'])) {
            self::assertWizardRefused($reason, static fn () => $reader->forTest($body));
        }
    }

    /**
     * @return array<string, array{string, array<mixed>}>
     */
    public static function refusedBodies(): array
    {
        return [
            'no provider' => ['provider', []],
            'a provider that is no code' => ['provider', ['provider' => 'Test Hosted']],
            'a provider that is no text' => ['provider', ['provider' => ['test_hosted']]],
            'an endpoint that is no text' => ['endpoint', ['provider' => 'test_hosted', 'endpoint' => 42]],
            'a key that is no text' => ['credential', ['provider' => 'test_hosted', 'credential' => true]],
            'a model that is no text' => ['model', ['provider' => 'test_hosted', 'model' => ['a']]],
            'a stronger model that is no text' => [
                'strong_model',
                ['provider' => 'test_hosted', 'strongModel' => 1.5],
            ],
            'prices that are no object' => ['prices', ['provider' => 'test_hosted', 'prices' => '1.25']],
            'a price without its output' => [
                'prices',
                ['provider' => 'test_hosted', 'prices' => ['m' => ['in' => '1']]],
            ],
            'a price that is a number' => [
                'prices',
                ['provider' => 'test_hosted', 'prices' => ['m' => ['in' => 1.25, 'out' => '5']]],
            ],
        ];
    }
}
