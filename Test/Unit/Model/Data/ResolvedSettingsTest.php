<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Data;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ResolvedSettingsFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use PHPUnit\Framework\TestCase;

class ResolvedSettingsTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var ResolvedSettingsFactory
     */
    private ResolvedSettingsFactory $settings;
    /**
     * @var ThresholdsInterface
     */
    private ThresholdsInterface $thresholds;

    protected function setUp(): void
    {
        $this->settings = new ResolvedSettingsFactory();
        $this->thresholds = (new ThresholdsFactory())->create(0.85, 0.15);
    }

    public function testEnabledSettingsCarryTheirConnection(): void
    {
        $provider = (new ProviderFactory())->create(
            'example_provider',
            'Example provider',
            'example_protocol',
            [Ability::Decision],
            'https://api.example.com',
            '',
            false,
            false
        );
        $connection = (new ConnectionFactory())->create($provider, 'https://api.example.com', '', '');

        $settings = $this->settings->enabled($connection, $this->thresholds, 200);

        self::assertTrue($settings->isEnabled());
        self::assertSame($connection, $settings->getConnection());
        self::assertSame($this->thresholds, $settings->getThresholds());
        self::assertSame(200, $settings->getDailyLimit());
    }

    public function testSettingsWithoutAConnectionHaveNone(): void
    {
        $on = $this->settings->withoutConnection(true, $this->thresholds, 0);
        $off = $this->settings->withoutConnection(false, $this->thresholds, 5);

        self::assertTrue($on->isEnabled());
        self::assertNull($on->getConnection());
        self::assertSame(0, $on->getDailyLimit());
        self::assertFalse($off->isEnabled());
        self::assertNull($off->getConnection());
    }

    public function testANegativeDailyLimitIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_DAILY_LIMIT,
            fn () => $this->settings->withoutConnection(true, $this->thresholds, -1)
        );
    }
}
