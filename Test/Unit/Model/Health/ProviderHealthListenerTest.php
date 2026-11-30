<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Health;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Model\Health\ProviderHealthListener;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A refused key pauses its provider from the first refusal; an answered call ends the pause; nothing else touches it
 */
class ProviderHealthListenerTest extends TestCase
{
    /**
     * @var ProviderHealthStore
     */
    private ProviderHealthStore $store;
    /**
     * @var Clock
     */
    private Clock $clock;
    /**
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->store = new ProviderHealthStore();
        $this->clock = new Clock(1773565500);
        $this->logger = new Logger();
    }

    public function testAnUnauthorizedCallMarksItsProviderOnceAndKeepsTheFirstMoment(): void
    {
        $listener = $this->listener();

        $listener->onCall(self::call(Outcome::Failed, 'unauthorized'));
        $this->clock->now += 3600;
        $listener->onCall(self::call(Outcome::Failed, 'unauthorized'));

        self::assertSame(['test_provider' => '2026-03-15 09:05:00'], $this->store->rows);
        self::assertSame([], $this->logger->lines);
    }

    public function testAnAnsweredCallClearsItsProvider(): void
    {
        $this->store->rows = ['test_provider' => '2026-03-15 09:05:00', 'other_provider' => '2026-03-15 09:00:00'];

        $this->listener()->onCall(self::call(Outcome::Answered));

        self::assertSame(['other_provider' => '2026-03-15 09:00:00'], $this->store->rows);
    }

    #[DataProvider('callsThatSayNothingAboutTheKey')]
    public function testEveryOtherCallChangesNothing(Outcome $outcome, string $reason): void
    {
        $this->store->rows = ['test_provider' => '2026-03-15 09:05:00'];

        $this->listener()->onCall(self::call($outcome, $reason));
        $this->store->rows = [];
        $this->listener()->onCall(self::call($outcome, $reason));

        self::assertSame([], $this->store->writes);
    }

    /**
     * @return array<string, array{0: Outcome, 1: string}>
     */
    public static function callsThatSayNothingAboutTheKey(): array
    {
        return [
            'timed out' => [Outcome::TimedOut, 'timeout'],
            'rate limited' => [Outcome::Failed, 'rate_limited'],
            'server error' => [Outcome::Failed, 'server_error'],
            'adapter threw' => [Outcome::Failed, 'exception'],
            'malformed' => [Outcome::Malformed, 'schema'],
            'refused by the model' => [Outcome::Refused, 'refusal'],
            'unauthorized but not failed' => [Outcome::Malformed, 'unauthorized'],
        ];
    }

    public function testACallWithoutAProviderChangesNothing(): void
    {
        $this->listener()->onCall(self::call(Outcome::Failed, 'unauthorized', ''));

        self::assertSame([], $this->store->writes);
    }

    public function testAWriteThatFailsIsLoggedAndNeverFailsTheCall(): void
    {
        $this->store->failure = new \RuntimeException('The table is gone.');

        $this->listener()->onCall(self::call(Outcome::Failed, 'unauthorized'));
        $this->listener()->onCall(self::call(Outcome::Answered));

        self::assertCount(2, $this->logger->lines);
        self::assertStringStartsWith('critical The AI provider health could not be updated', $this->logger->lines[0]);
        self::assertStringContainsString('"provider":"test_provider"', $this->logger->lines[0]);
    }

    private function listener(): ProviderHealthListener
    {
        return new ProviderHealthListener(
            new ProviderHealth($this->store, $this->clock, new UtcCalendar(), new MomentFactory()),
            $this->logger
        );
    }

    private static function call(
        Outcome $outcome,
        string $reason = '',
        string $provider = 'test_provider'
    ): CallRecordInterface {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            $outcome,
            new Usage(0, 0, 1),
            300,
            $provider,
            $provider === '' ? '' : 'test-model',
            $reason
        );
    }
}
