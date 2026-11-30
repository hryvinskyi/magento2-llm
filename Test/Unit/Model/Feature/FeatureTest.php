<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FeatureTest extends TestCase
{
    use AssertsRefusal;

    public function testAFeatureIsDeclaredWithPlainValues(): void
    {
        $feature = new Feature(
            'sample_feature',
            'Sample feature',
            'decision',
            'Acme_Sample',
            'A name and a path leave the store.',
            50
        );

        self::assertSame('sample_feature', $feature->getKey());
        self::assertSame(Ability::Decision, $feature->getAbility());
        self::assertSame('Acme_Sample', $feature->getModuleName());
        self::assertSame('A name and a path leave the store.', $feature->getDisclosure());
        self::assertSame(50, $feature->getDefaultDailyLimit());
    }

    public function testTheLabelAndTheDisclosureComeBackExactlyAsDeclared(): void
    {
        $feature = new Feature('sample', '  Sample %1 feature ', 'writing', 'Acme_Sample', ' What leaves. ');

        self::assertSame('  Sample %1 feature ', $feature->getLabel());
        self::assertSame(' What leaves. ', $feature->getDisclosure());
    }

    public function testAFeatureDeclaredWithoutADailyLimitHasTwoHundred(): void
    {
        $feature = new Feature('sample', 'Sample', 'writing', 'Acme_Sample', 'What leaves.');

        self::assertSame(200, $feature->getDefaultDailyLimit());
    }

    public function testAFeatureDeclaredWithZeroHasNoLimit(): void
    {
        $feature = new Feature('sample', 'Sample', 'writing', 'Acme_Sample', 'What leaves.', 0);

        self::assertSame(0, $feature->getDefaultDailyLimit());
    }

    /**
     * @param string $reason
     * @param array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int} $arguments
     */
    #[DataProvider('invalidDeclarations')]
    public function testEveryInvalidDeclarationIsRefused(string $reason, array $arguments): void
    {
        self::assertDeclarationRefused($reason, static fn () => new Feature(...$arguments));
    }

    /**
     * @return array<string, array{0: string, 1: array{0: string, 1: string, 2: string, 3: string, 4: string, 5: int}}>
     */
    public static function invalidDeclarations(): array
    {
        $key = InvalidDeclarationException::REASON_FEATURE_KEY;

        return [
            'key with capitals' => [$key, ['Sample', 'Label', 'writing', 'Acme_Sample', 'Disclosure.', 1]],
            'key with a hyphen' => [$key, ['sample-feature', 'Label', 'writing', 'Acme_Sample', 'Disclosure.', 1]],
            'empty key' => [$key, ['', 'Label', 'writing', 'Acme_Sample', 'Disclosure.', 1]],
            'unknown ability' => [
                InvalidDeclarationException::REASON_ABILITY,
                ['sample', 'Label', 'chat', 'Acme_Sample', 'Disclosure.', 1],
            ],
            'blank label' => [
                InvalidDeclarationException::REASON_LABEL,
                ['sample', ' ', 'writing', 'Acme_Sample', 'Disclosure.', 1],
            ],
            'module name without vendor' => [
                InvalidDeclarationException::REASON_MODULE_NAME,
                ['sample', 'Label', 'writing', 'Sample', 'Disclosure.', 1],
            ],
            'blank disclosure' => [
                InvalidDeclarationException::REASON_DISCLOSURE,
                ['sample', 'Label', 'writing', 'Acme_Sample', '', 1],
            ],
            'negative daily limit' => [
                InvalidDeclarationException::REASON_DAILY_LIMIT,
                ['sample', 'Label', 'writing', 'Acme_Sample', 'Disclosure.', -1],
            ],
        ];
    }
}
