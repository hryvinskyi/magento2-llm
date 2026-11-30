<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Model\Budget\Budget;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Connection\ConnectionResolver;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Feature\FeatureAvailability;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Feature\FeatureStateOutcomes;
use Hryvinskyi\Llm\Model\Feature\FeatureStateReader;
use Hryvinskyi\Llm\Model\Health\ProviderHealth;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Model\Settings\CallLimits;
use Hryvinskyi\Llm\Model\Settings\DecisionThresholds;
use Hryvinskyi\Llm\Model\Settings\FeatureSettings;
use Hryvinskyi\Llm\Model\Settings\ThresholdRules;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\BudgetStore;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits as FakeCallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\ConnectionFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingRepository;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureStandingFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureStateFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Money;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\MomentFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderHealthStore;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderStatusFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ResolvedSettingsFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ThresholdsFactory;
use PHPUnit\Framework\TestCase;

/**
 * What a consumer learns about whether a call for its feature would be sent: the feature's state as an outcome
 */
class FeatureAvailabilityTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * @var ModuleSettings
     */
    private ModuleSettings $module;
    /**
     * @var ProviderSettings
     */
    private ProviderSettings $providerSettings;
    /**
     * @var FeatureSettingRepository
     */
    private FeatureSettingRepository $stored;
    /**
     * @var BudgetStore
     */
    private BudgetStore $budgetStore;
    /**
     * @var Money
     */
    private Money $money;
    /**
     * @var ProviderHealthStore
     */
    private ProviderHealthStore $health;

    protected function setUp(): void
    {
        $this->health = new ProviderHealthStore();
        $this->budgetStore = new BudgetStore();
        $this->money = new Money(new Clock(1767225600), new FakeCallLimits());
        $this->module = new ModuleSettings(true, ['writing' => 'test_writer']);
        $this->providerSettings = (new ProviderSettings())->set('test_writer', 'sk-test-credential-0d9e');
        $this->stored = new FeatureSettingRepository(
            self::testFeatures(),
            new FeatureSettingRules(self::testFeatures(), new ProviderEligibility(self::testProviders()))
        );
    }

    public function testAFeatureNobodySwitchedOnIsOff(): void
    {
        self::assertSame(Outcome::Off, $this->availability()->refusalFor('test_write'));
    }

    public function testEveryFeatureIsOffWhileTheModuleIsOff(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->module->enabled = false;

        self::assertSame(Outcome::Off, $this->availability()->refusalFor('test_write'));
    }

    public function testAFeatureWithoutAProviderIsNotConfigured(): void
    {
        $this->stored->save(new FeatureSetting('test_decide', true));

        self::assertSame(Outcome::NotConfigured, $this->availability()->refusalFor('test_decide'));
    }

    public function testAFeatureWhoseProviderHasNoCredentialIsNotConfigured(): void
    {
        $this->providerSettings->set('test_writer');
        $this->stored->save(new FeatureSetting('test_write', true));

        self::assertSame(Outcome::NotConfigured, $this->availability()->refusalFor('test_write'));
    }

    public function testAServedFeatureIsAvailable(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));

        self::assertNull($this->availability()->refusalFor('test_write'));
    }

    public function testAFeatureThatSpentItsDeclaredLimitIsOverBudget(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->spentToday('test_write', 50);

        self::assertSame(Outcome::OverBudget, $this->availability()->refusalFor('test_write'));
    }

    public function testAFeatureOneAttemptBelowItsLimitIsAvailable(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->spentToday('test_write', 49);

        self::assertNull($this->availability()->refusalFor('test_write'));
    }

    public function testTheMerchantsLimitDecides(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true, null, null, 5));
        $this->spentToday('test_write', 5);

        self::assertSame(Outcome::OverBudget, $this->availability()->refusalFor('test_write'));
    }

    public function testALimitOfZeroIsNeverOverBudget(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true, null, null, 0));
        $this->spentToday('test_write', 100000);

        self::assertNull($this->availability()->refusalFor('test_write'));
    }

    public function testYesterdaysAttemptsDoNotCount(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->budgetStore->rows['test_write']['2025-12-31'] = 50;

        self::assertNull($this->availability()->refusalFor('test_write'));
    }

    public function testOffAndNotConfiguredComeBeforeTheLimit(): void
    {
        $this->spentToday('test_write', 50);
        $this->spentToday('test_decide', 200);
        $this->stored->save(new FeatureSetting('test_decide', true));

        self::assertSame(Outcome::Off, $this->availability()->refusalFor('test_write'));
        self::assertSame(Outcome::NotConfigured, $this->availability()->refusalFor('test_decide'));
    }

    public function testAskingReservesNothing(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->spentToday('test_write', 10);

        $this->availability()->refusalFor('test_write');

        self::assertSame([], $this->budgetStore->calls);
        self::assertSame(10, $this->budgetStore->rows['test_write']['2026-01-01']);
    }

    public function testAFeatureOverTheMoneyBudgetIsOverBudget(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->money->prices->price('test_writer', 'writer-model', 1000, 2000);
        $this->money->settings->budgetNano = 5000;
        $this->money->store->spent['2026-01'] = 4000;
        $this->money->store->reservations[1] = [
            'month' => '2026-01',
            'amount' => 1000,
            'expiresAt' => '2026-01-01 00:01:10',
        ];

        self::assertSame(Outcome::OverBudget, $this->availability()->refusalFor('test_write'));
    }

    public function testAFeatureWithAManuallyPricedConnectionOverTheMoneyBudgetIsOverBudget(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->money->prices->price('test_writer', 'writer-model', 1000, 2000, PriceSource::Manual);
        $this->money->settings->budgetNano = 5000;
        $this->money->store->spent['2026-01'] = 5000;

        self::assertSame(Outcome::OverBudget, $this->availability()->refusalFor('test_write'));
    }

    public function testAFeatureWithAnUnpricedConnectionIsNeverStoppedByMoney(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->money->settings->budgetNano = 5000;
        $this->money->store->spent['2026-01'] = 9000;

        self::assertNull($this->availability()->refusalFor('test_write'));
    }

    public function testMoneyStopsNothingWithoutABudgetOrUnderTheWarnPolicyOrBelowTheBudget(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->money->prices->price('test_writer', 'writer-model', 1000, 2000);
        $this->money->store->spent['2026-01'] = 9000;
        self::assertNull($this->availability()->refusalFor('test_write'));

        $this->money->settings->budgetNano = 5000;
        $this->money->settings->policy = AtLimitPolicy::Warn;
        self::assertNull($this->availability()->refusalFor('test_write'));

        $this->money->settings->policy = AtLimitPolicy::Pause;
        $this->money->store->spent['2026-01'] = 4999;
        self::assertNull($this->availability()->refusalFor('test_write'));
        self::assertSame([], $this->money->store->reserveCalls);
    }

    public function testAFeatureWhoseProviderRefusedTheKeyIsNotConfigured(): void
    {
        $this->stored->save(new FeatureSetting('test_write', true));
        $this->health->rows['test_writer'] = '2026-01-01 00:00:00';

        self::assertSame(Outcome::NotConfigured, $this->availability()->refusalFor('test_write'));
    }

    public function testTheAnswerAgreesWithTheFeaturesStateForEveryState(): void
    {
        $outcomes = new FeatureStateOutcomes();
        $seen = [];
        foreach (FeatureState::cases() as $state) {
            $this->setUp();
            $this->arrange($state);

            self::assertSame($state, $this->reader()->of('test_write')->getState(), $state->value);
            self::assertSame(
                $outcomes->outcomeOf($state),
                $this->availability()->refusalFor('test_write'),
                $state->value
            );
            $seen[] = $state->value;
        }

        self::assertCount(7, $seen);
    }

    public function testAnUnregisteredKeyIsAProgrammingError(): void
    {
        $this->expectException(UnknownFeatureException::class);

        $this->availability()->refusalFor('nobody_registers_this');
    }

    /**
     * Bring `test_write` into a state through its settings, the health, the money and today's count
     *
     * @param FeatureState $state
     * @return void
     */
    private function arrange(FeatureState $state): void
    {
        if ($state === FeatureState::FeatureOff) {
            return;
        }
        $this->stored->save(new FeatureSetting('test_write', true));
        $arrangements = [
            FeatureState::ModuleOff->value => function (): void {
                $this->module->enabled = false;
            },
            FeatureState::NotConfigured->value => function (): void {
                $this->providerSettings->set('test_writer');
            },
            FeatureState::KeyRefused->value => function (): void {
                $this->health->rows['test_writer'] = '2026-01-01 00:00:00';
            },
            FeatureState::BudgetPaused->value => function (): void {
                $this->money->prices->price('test_writer', 'writer-model', 1000, 2000);
                $this->money->settings->budgetNano = 5000;
                $this->money->store->spent['2026-01'] = 5000;
            },
            FeatureState::DailyLimitReached->value => function (): void {
                $this->spentToday('test_write', 50);
            },
        ];
        if (isset($arrangements[$state->value])) {
            $arrangements[$state->value]();
        }
    }

    private function availability(): FeatureAvailability
    {
        return new FeatureAvailability($this->reader(), new FeatureStateOutcomes());
    }

    private function reader(): FeatureStateReader
    {
        $providers = self::testProviders();
        $clock = new Clock(1767225600);
        $health = new ProviderHealth($this->health, $clock, new UtcCalendar(), new MomentFactory());

        return new FeatureStateReader(
            new FeatureSettings(
                self::testFeatures(),
                $this->stored,
                $this->module,
                new DecisionThresholds($this->module, new ThresholdRules(), new ThresholdsFactory()),
                new ProviderEligibility($providers),
                new ConnectionResolver(
                    $providers,
                    $this->providerSettings,
                    new EndpointRules(),
                    new ConnectionFactory(),
                    new ProviderStatusFactory(),
                    new CallLimits($this->module),
                    $health,
                    new EffectiveModel($this->providerSettings)
                ),
                new ResolvedSettingsFactory(),
                $this->providerSettings,
                new FeatureStandingFactory()
            ),
            $health,
            $this->money->spending(),
            new Budget($this->budgetStore, $clock, new UtcCalendar()),
            new MonthCalendar($clock),
            new UtcCalendar(),
            $clock,
            new MomentFactory(),
            new FeatureStateFactory()
        );
    }

    private function spentToday(string $featureKey, int $attempts): void
    {
        $this->budgetStore->rows[$featureKey]['2026-01-01'] = $attempts;
    }
}
