<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Model\Data\FeatureStateValue;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Journal\JournalSettingsInterface;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Model\Settings\FeatureStanding;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\AttentionRules;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\BudgetUsedUpRule;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\BudgetWarningRule;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\KeyRefusedRule;
use Hryvinskyi\Llm\Model\Usage\Answer\BudgetAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\ConnectionAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureLines;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureStateAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\SummaryAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageMonths;
use Hryvinskyi\Llm\Model\Usage\Answer\UtcTimes;
use Hryvinskyi\Llm\Model\Usage\DailyUsageInterface;
use Hryvinskyi\Llm\Model\Usage\DayFigures;
use Hryvinskyi\Llm\Model\Usage\FeatureFigures;
use Hryvinskyi\Llm\Model\Usage\FeatureUsageInterface;
use Hryvinskyi\Llm\Model\Usage\MonthFigures;
use Hryvinskyi\Llm\Model\Usage\MonthSummaryInterface;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLinks;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingRepository;
use PHPUnit\Framework\TestCase;

/**
 * The summary puts a month's facts, budget, features and days together with the connection now: each feature's line
 * carries its words, its model when a call would be sent, its month and its state; the attention strip is chosen from
 * the budget and the connection, budget reasons only on the current month
 *
 * @phpstan-import-type Connection from ConnectionAnswer
 * @phpstan-import-type Budget from BudgetAnswer
 */
class SummaryTest extends TestCase
{
    use BuildsUsageFeatures;
    use DeclaresTestProviders;

    /**
     * 15 November 2026, 10:00 UTC
     */
    private const NOW = 1_794_736_800;

    public function testEachFeatureLineCarriesItsWordsModelMonthSwitchAndState(): void
    {
        $lines = $this->featureLines()->of([
            new FeatureFigures('usage_write', 'Write a line', 798, 3, 244_100, 48_200, 485_100_000, 0),
            new FeatureFigures('usage_decide', 'Decide a thing', 0, 0, 0, 0, 0, 0),
        ]);

        self::assertSame(
            [
                'key' => 'usage_write',
                'label' => 'Write a line',
                'moduleLabel' => 'Test product',
                'places' => ['Screen one', 'Screen two'],
                'model' => 'writer-model',
                'calls' => 798,
                'failed' => 3,
                'inputTokens' => 244_100,
                'outputTokens' => 48_200,
                'costNano' => 485_100_000,
                'unpriced' => 0,
                'enabled' => true,
                'state' => ['state' => 'budget_paused', 'since' => null, 'until' => '2026-12-01T00:00:00Z'],
            ],
            $lines[0]
        );
        self::assertSame('Test_Module', $lines[1]['moduleLabel'], 'An undeclared module label is the module name.');
        self::assertSame([], $lines[1]['places']);
        self::assertNull($lines[1]['model'], 'No call would be sent for a feature that is off.');
        self::assertFalse($lines[1]['enabled']);
        self::assertSame('feature_off', $lines[1]['state']['state']);
    }

    public function testTheSummaryOfTheCurrentMonthPutsTheBlocksTogetherAndChoosesTheStrip(): void
    {
        $summary = $this->summary(1.04, null)->forMonth('2026-11');

        self::assertSame('2026-11', $summary['month']);
        self::assertTrue($summary['currentMonth']);
        self::assertCount(13, $summary['months']);
        self::assertSame(
            [
                'calls' => 1284,
                'failed' => 7,
                'failedShare' => 7 / 1284,
                'inputTokens' => 412_300,
                'outputTokens' => 76_900,
                'unpricedCalls' => 0,
            ],
            $summary['facts']
        );
        self::assertSame('budget_used_up', $summary['attention']);
        self::assertSame([['day' => '2026-11-14', 'calls' => 41, 'costNano' => 120_000]], $summary['days']);
        self::assertSame(['keepsTexts' => true, 'textDays' => 90, 'retentionDays' => 90], $summary['journal']);
        self::assertSame(['usage_write', 'usage_decide'], array_column($summary['features'], 'key'));
        self::assertNull($summary['tryIt']);
    }

    public function testAPastMonthShowsNoBudgetReasonButARefusedKeyStill(): void
    {
        self::assertSame('none', $this->summary(1.5, null)->forMonth('2026-10')['attention']);
        self::assertSame('key_refused', $this->summary(1.5, '2026-11-15T13:40:00Z')->forMonth('2026-10')['attention']);
        self::assertFalse($this->summary(1.5, null)->forMonth('2026-10')['currentMonth']);
    }

    public function testAnInactiveBudgetShowsNoBudgetReason(): void
    {
        self::assertSame('none', $this->summary(1.5, null, true)->forMonth('2026-11')['attention']);
    }

    /**
     * The summary over a month that spent a share of its budget, a connection refused since a moment or not, and a
     * budget inactive because the model is unpriced or not
     *
     * @param float $shareUsed
     * @param string|null $refusedSince
     * @param bool $inactiveUnpriced
     * @return SummaryAnswer
     */
    private function summary(float $shareUsed, ?string $refusedSince, bool $inactiveUnpriced = false): SummaryAnswer
    {
        $month = new MonthFigures(
            '2026-11',
            1284,
            7,
            412_300,
            76_900,
            0,
            (int) round(5_000_000_000 * $shareUsed),
            AtLimitPolicy::Pause,
            '2026-12-01 00:00:00',
            0,
            5_000_000_000,
            $shareUsed
        );
        $summaries = $this->createStub(MonthSummaryInterface::class);
        $summaries->method('forMonth')->willReturn($month);
        $featureUsage = $this->createStub(FeatureUsageInterface::class);
        $featureUsage->method('forMonth')->willReturn([
            new FeatureFigures('usage_write', 'Write a line', 1284, 7, 412_300, 76_900, 5_000_000_000, 0),
            new FeatureFigures('usage_decide', 'Decide a thing', 0, 0, 0, 0, 0, 0),
        ]);
        $daily = $this->createStub(DailyUsageInterface::class);
        $daily->method('forMonth')->willReturn([new DayFigures('2026-11-14', 41, 120_000)]);
        $connection = $this->createStub(ConnectionAnswer::class);
        $connection->method('now')->willReturn($this->connection($refusedSince));
        $budget = $this->createStub(BudgetAnswer::class);
        $budget->method('of')->willReturn($this->budget($shareUsed, $inactiveUnpriced));
        $journal = $this->createStub(JournalSettingsInterface::class);
        $journal->method('keepsTexts')->willReturn(true);
        $journal->method('textDays')->willReturn(90);
        $journal->method('retentionDays')->willReturn(90);
        $links = $this->createStub(ConnectionLinks::class);
        $links->method('tryIt')->willReturn(null);

        return new SummaryAnswer(
            new UsageMonths(new MonthCalendar(new Clock(self::NOW))),
            $summaries,
            $featureUsage,
            $daily,
            $connection,
            $budget,
            $this->featureLines(),
            new AttentionRules([
                'budget_used_up' => new BudgetUsedUpRule(),
                'key_refused' => new KeyRefusedRule(),
                'budget_80' => new BudgetWarningRule(),
            ]),
            $journal,
            $links
        );
    }

    /**
     * The feature lines over the test features: `usage_write` on and served by `writer-model`, its budget paused;
     * `usage_decide` off
     *
     * @return FeatureLines
     */
    private function featureLines(): FeatureLines
    {
        $settings = new FeatureSettingRepository(
            self::usageFeatures(),
            new FeatureSettingRules(self::usageFeatures(), new ProviderEligibility(self::testProviders()))
        );
        $settings->plant(new FeatureSetting('usage_write', true));
        $model = $this->createStub(ConnectionInterface::class);
        $model->method('getModel')->willReturn('writer-model');
        $served = $this->createStub(ResolvedSettingsInterface::class);
        $served->method('isEnabled')->willReturn(true);
        $served->method('getConnection')->willReturn($model);
        $off = $this->createStub(ResolvedSettingsInterface::class);
        $off->method('isEnabled')->willReturn(false);
        $off->method('getConnection')->willReturn(null);
        $standings = $this->createStub(FeatureStandingsInterface::class);
        $standings->method('standing')->willReturnMap([
            ['usage_write', new FeatureStanding($served, 'test_writer')],
            ['usage_decide', new FeatureStanding($off, '', FeatureState::FeatureOff)],
        ]);
        $states = $this->createStub(FeatureStateReaderInterface::class);
        $states->method('of')->willReturnMap([
            [
                'usage_write',
                new FeatureStateValue(
                    FeatureState::BudgetPaused,
                    null,
                    new \DateTimeImmutable('2026-12-01T00:00:00Z')
                ),
            ],
            ['usage_decide', new FeatureStateValue(FeatureState::FeatureOff)],
        ]);

        return new FeatureLines(
            self::usageFeatures(),
            self::usagePresentations(),
            $settings,
            $standings,
            $states,
            new FeatureStateAnswer(new UtcTimes())
        );
    }

    /**
     * A connection block refused since a moment, or working
     *
     * @param string|null $refusedSince
     * @return Connection
     */
    private function connection(?string $refusedSince): array
    {
        return [
            'provider' => ['code' => 'test_writer', 'label' => 'Test writer', 'icon' => 'bolt'],
            'enabled' => true,
            'usable' => $refusedSince === null,
            'refusal' => $refusedSince === null ? null : 'credential_refused',
            'refusedSince' => $refusedSince,
            'lastCall' => null,
        ];
    }

    /**
     * A budget block of $5.00 with a share used
     *
     * @param float $shareUsed
     * @param bool $inactiveUnpriced
     * @return Budget
     */
    private function budget(float $shareUsed, bool $inactiveUnpriced): array
    {
        return [
            'spentNano' => (int) round(5_000_000_000 * $shareUsed),
            'budgetNano' => 5_000_000_000,
            'policy' => 'pause',
            'shareUsed' => $shareUsed,
            'resetsAt' => '2026-12-01T00:00:00Z',
            'projectedNano' => 0,
            'runsOutOn' => null,
            'unpricedCalls' => 0,
            'warnsAt80' => true,
            'model' => 'writer-model',
            'priceSource' => $inactiveUnpriced ? 'none' : 'catalogue',
            'pricesAsOf' => null,
            'inactiveUnpriced' => $inactiveUnpriced,
        ];
    }
}
