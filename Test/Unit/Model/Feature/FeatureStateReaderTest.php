<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Model\Budget\Budget;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Data\Connection;
use Hryvinskyi\Llm\Model\Feature\FeatureStateReader;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetStore;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureStandings;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureStateFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Money;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A feature's state, decided in the order a call decides: standing, money, daily limit
 *
 * The clock shows 15 March 2026, 13:40 UTC; `test_feature` is served by `test_provider` with a limit of 50 a day.
 */
class FeatureStateReaderTest extends TestCase
{
    private const NOW = 1773582000;
    private const NEXT_MONTH = 1775001600;
    private const NEXT_MIDNIGHT = 1773619200;
    private const REFUSED_AT = 1773565500;

    /**
     * @var FeatureStandings
     */
    private FeatureStandings $standings;
    /**
     * @var ProviderHealthStore
     */
    private ProviderHealthStore $healthStore;
    /**
     * @var Money
     */
    private Money $money;
    /**
     * @var BudgetStore
     */
    private BudgetStore $budgetStore;
    /**
     * @var Clock
     */
    private Clock $clock;

    protected function setUp(): void
    {
        $this->clock = new Clock(self::NOW);
        $this->standings = new FeatureStandings(new Connection(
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
            'sk-test-credential-5e0a'
        ));
        $this->healthStore = new ProviderHealthStore();
        $this->money = new Money($this->clock, new CallLimits());
        $this->budgetStore = new BudgetStore();
    }

    public function testAServedFeatureWithMoneyAndAttemptsLeftIsAvailable(): void
    {
        $state = $this->reader()->of('test_feature');

        self::assertSame(FeatureState::Available, $state->getState());
        self::assertNull($state->getSince());
        self::assertNull($state->getUntil());
    }

    #[DataProvider('stops')]
    public function testAStopBeforeTheMoneyIsTheStateWithoutMoments(FeatureState $stop): void
    {
        $this->standings->stopped($stop);
        $this->spendTheBudget();
        $this->spendToday(50);

        $state = $this->reader()->of('test_feature');

        self::assertSame($stop, $state->getState());
        self::assertNull($state->getSince());
        self::assertNull($state->getUntil());
    }

    /**
     * @return array<string, array{0: FeatureState}>
     */
    public static function stops(): array
    {
        return [
            'module off' => [FeatureState::ModuleOff],
            'feature off' => [FeatureState::FeatureOff],
            'not configured' => [FeatureState::NotConfigured],
        ];
    }

    public function testARefusedKeySaysSinceTheFirstRefusalAndComesBeforeTheMoney(): void
    {
        $this->standings->stopped(FeatureState::KeyRefused);
        $this->healthStore->rows['test_provider'] = '2026-03-15 09:05:00';
        $this->spendTheBudget();

        $state = $this->reader()->of('test_feature');

        self::assertSame(FeatureState::KeyRefused, $state->getState());
        self::assertSame(self::REFUSED_AT, $state->getSince()?->getTimestamp());
        self::assertSame('+00:00', $state->getSince()->getTimezone()->getName());
        self::assertNull($state->getUntil());
    }

    public function testARefusalClearedSinceTheStandingWasReadStillSaysRefusedWithoutAMoment(): void
    {
        $this->standings->stopped(FeatureState::KeyRefused);

        $state = $this->reader()->of('test_feature');

        self::assertSame(FeatureState::KeyRefused, $state->getState());
        self::assertNull($state->getSince());
    }

    public function testAUsedUpBudgetPausesUntilTheFirstOfNextMonthAndComesBeforeTheDailyLimit(): void
    {
        $this->spendTheBudget();
        $this->spendToday(50);

        $state = $this->reader()->of('test_feature');

        self::assertSame(FeatureState::BudgetPaused, $state->getState());
        self::assertNull($state->getSince());
        self::assertSame('2026-04-01 00:00:00', $state->getUntil()?->format('Y-m-d H:i:s'));
        self::assertSame(self::NEXT_MONTH, $state->getUntil()->getTimestamp());
    }

    public function testAnUnpricedConnectionIsNeverPausedByMoney(): void
    {
        $this->money->settings->budgetNano = 5000;
        $this->money->store->spent['2026-03'] = 9000;

        self::assertSame(FeatureState::Available, $this->reader()->of('test_feature')->getState());
    }

    public function testASpentDailyLimitWaitsUntilTheNextMidnight(): void
    {
        $this->spendToday(50);

        $state = $this->reader()->of('test_feature');

        self::assertSame(FeatureState::DailyLimitReached, $state->getState());
        self::assertNull($state->getSince());
        self::assertSame(self::NEXT_MIDNIGHT, $state->getUntil()?->getTimestamp());
    }

    public function testOneAttemptBelowTheLimitIsAvailable(): void
    {
        $this->spendToday(49);

        self::assertSame(FeatureState::Available, $this->reader()->of('test_feature')->getState());
    }

    public function testALimitOfZeroIsNeverReached(): void
    {
        $this->standings->served(0);
        $this->spendToday(100000);

        self::assertSame(FeatureState::Available, $this->reader()->of('test_feature')->getState());
    }

    public function testAskingReservesNothing(): void
    {
        $this->spendToday(10);
        $this->money->prices->price('test_provider', 'test-model', 1000, 2000);
        $this->money->settings->budgetNano = 5000;

        $this->reader()->of('test_feature');

        self::assertSame([], $this->budgetStore->calls);
        self::assertSame([], $this->money->store->reserveCalls);
        self::assertSame([], $this->healthStore->writes);
    }

    public function testAnUnregisteredKeyIsAProgrammingError(): void
    {
        $this->expectException(UnknownFeatureException::class);

        $this->reader()->of('nobody_registers_this');
    }

    private function reader(): FeatureStateReader
    {
        $moments = new MomentFactory();

        return new FeatureStateReader(
            $this->standings,
            new ProviderHealth($this->healthStore, $this->clock, new UtcCalendar(), $moments),
            $this->money->spending(),
            new Budget($this->budgetStore, $this->clock, new UtcCalendar()),
            new MonthCalendar($this->clock),
            new UtcCalendar(),
            $this->clock,
            $moments,
            new FeatureStateFactory()
        );
    }

    private function spendTheBudget(): void
    {
        $this->money->prices->price('test_provider', 'test-model', 1000, 2000);
        $this->money->settings->budgetNano = 5000;
        $this->money->store->spent['2026-03'] = 5000;
    }

    private function spendToday(int $attempts): void
    {
        $this->budgetStore->rows['test_feature']['2026-03-15'] = $attempts;
    }
}
