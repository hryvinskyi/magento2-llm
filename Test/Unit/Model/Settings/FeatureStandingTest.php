<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Settings;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Data\ResolvedSettings;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Settings\FeatureStanding;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A standing names a stop exactly when no call would be sent, and only a stop decided before the money
 */
class FeatureStandingTest extends TestCase
{
    public function testAServedFeatureHasNoStop(): void
    {
        $settings = new ResolvedSettings(true, new Thresholds(0.85, 0.15), 50, self::connection());
        $standing = new FeatureStanding($settings, 'test_provider');

        self::assertSame($settings, $standing->getSettings());
        self::assertNull($standing->getStop());
        self::assertSame('test_provider', $standing->getProviderCode());
    }

    public function testAnUnservedFeatureNamesItsStop(): void
    {
        $standing = new FeatureStanding(
            new ResolvedSettings(true, new Thresholds(0.85, 0.15), 50),
            'test_provider',
            FeatureState::KeyRefused
        );

        self::assertSame(FeatureState::KeyRefused, $standing->getStop());
    }

    #[DataProvider('invalidStandings')]
    public function testAStopThatDisagreesWithTheSettingsIsRefused(
        bool $enabled,
        bool $withConnection,
        ?FeatureState $stop
    ): void {
        $this->expectException(InvalidRequestException::class);

        new FeatureStanding(
            new ResolvedSettings(
                $enabled,
                new Thresholds(0.85, 0.15),
                50,
                $withConnection ? self::connection() : null
            ),
            'test_provider',
            $stop
        );
    }

    /**
     * @return array<string, array{0: bool, 1: bool, 2: FeatureState|null}>
     */
    public static function invalidStandings(): array
    {
        return [
            'a served feature with a stop' => [true, true, FeatureState::NotConfigured],
            'an unserved feature without a stop' => [true, false, null],
            'a feature that is off without a stop' => [false, true, null],
            'a stop decided by the money' => [true, false, FeatureState::BudgetPaused],
            'a stop decided by the daily limit' => [true, false, FeatureState::DailyLimitReached],
            'available as a stop' => [true, false, FeatureState::Available],
        ];
    }

    private static function connection(): ConnectionInterface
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
            'sk-test-credential-3f1c'
        );
    }
}
