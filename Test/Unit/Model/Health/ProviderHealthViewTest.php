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
use Hryvinskyi\Llm\Model\Health\ProviderHealthView;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use PHPUnit\Framework\TestCase;

/**
 * The admin screens see each declared provider that refused its key, since when, and what its next call ends with
 */
class ProviderHealthViewTest extends TestCase
{
    use DeclaresTestProviders;

    public function testOnlyDeclaredRefusedProvidersAreListedWithTheirSinceAndNextReason(): void
    {
        $store = new ProviderHealthStore();
        $store->rows = ['test_writer' => '2026-03-15 09:05:00', 'gone_provider' => '2026-03-14 00:00:00'];

        $refused = $this->view($store)->refused();

        self::assertSame(['test_writer'], array_keys($refused));
        self::assertSame(1773565500, $refused['test_writer']['since']->getTimestamp());
        self::assertSame('credential_refused', $refused['test_writer']['reason']);
    }

    public function testOneProvidersSinceAndNextReason(): void
    {
        $store = new ProviderHealthStore();
        $store->rows = ['test_writer' => '2026-03-15 09:05:00'];
        $view = $this->view($store);

        self::assertSame(1773565500, $view->refusedSince('test_writer')?->getTimestamp());
        self::assertSame('credential_refused', $view->nextCallReason('test_writer'));
        self::assertNull($view->refusedSince('test_decider'));
        self::assertSame('', $view->nextCallReason('test_decider'));
    }

    private function view(ProviderHealthStore $store): ProviderHealthView
    {
        return new ProviderHealthView(
            new ProviderHealth($store, new Clock(), new UtcCalendar(), new MomentFactory()),
            self::testProviders()
        );
    }
}
