<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Health;

use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use PHPUnit\Framework\TestCase;

/**
 * A refusal is kept at the module clock's moment in UTC and read back as a UTC date
 */
class ProviderHealthTest extends TestCase
{
    public function testARefusalIsKeptAtTheClocksMomentInUtcWhateverPhpsTimeZone(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Auckland');
        try {
            $store = new ProviderHealthStore();
            $health = $this->health($store, new Clock(1773565500));

            $health->markRefused('test_provider');

            self::assertSame(['test_provider' => '2026-03-15 09:05:00'], $store->rows);
            $since = $health->refusedSince('test_provider');
            self::assertSame(1773565500, $since?->getTimestamp());
            self::assertSame('+00:00', $since->getTimezone()->getName());
        } finally {
            date_default_timezone_set($zone);
        }
    }

    public function testAProviderThatIsNotRefusedHasNoSince(): void
    {
        self::assertNull($this->health(new ProviderHealthStore(), new Clock())->refusedSince('test_provider'));
    }

    public function testEveryRefusalIsListedByProvider(): void
    {
        $store = new ProviderHealthStore();
        $store->rows = ['test_provider' => '2026-03-15 09:05:00', 'other_provider' => '2026-03-14 00:00:00'];

        $refusals = $this->health($store, new Clock())->refusals();

        self::assertSame(['test_provider', 'other_provider'], array_keys($refusals));
        self::assertSame(1773565500, $refusals['test_provider']->getTimestamp());
        self::assertSame(1773446400, $refusals['other_provider']->getTimestamp());
    }

    public function testClearingEndsThePause(): void
    {
        $store = new ProviderHealthStore();
        $store->rows = ['test_provider' => '2026-03-15 09:05:00'];
        $health = $this->health($store, new Clock());

        $health->clear('test_provider');
        $health->clear('test_provider');

        self::assertNull($health->refusedSince('test_provider'));
        self::assertSame([['clear', 'test_provider'], ['clear', 'test_provider']], $store->writes);
    }

    private function health(ProviderHealthStore $store, Clock $clock): ProviderHealth
    {
        return new ProviderHealth($store, $clock, new UtcCalendar(), new MomentFactory());
    }
}
