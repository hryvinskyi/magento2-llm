<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Journal\JournalSettingsInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\AttentionRules;
use Hryvinskyi\Llm\Model\Usage\DailyUsageInterface;
use Hryvinskyi\Llm\Model\Usage\FeatureUsageInterface;
use Hryvinskyi\Llm\Model\Usage\MonthFigures;
use Hryvinskyi\Llm\Model\Usage\MonthSummaryInterface;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLinks;
use Magento\Framework\Exception\LocalizedException;

/**
 * Everything the Usage page shows for a month but its request log: the months it may show, the connection, the
 * budget, the month's facts, the one reason the attention strip shows, each feature's line, each day's cost, what the
 * journal keeps, and where a feature can be tried
 *
 * The connection, the features' states and the attention strip are about now, whatever month is shown; a budget
 * reason shows only on the current month. The month's counts come from the daily usage and its spend from the month's
 * money, so they stay whole however briefly the journal keeps its lines.
 *
 * @phpstan-import-type Connection from ConnectionAnswer
 * @phpstan-import-type Budget from BudgetAnswer
 * @phpstan-import-type FeatureLine from FeatureLines
 * @phpstan-type Facts array{
 *     calls: int,
 *     failed: int,
 *     failedShare: float,
 *     inputTokens: int,
 *     outputTokens: int,
 *     unpricedCalls: int
 * }
 * @phpstan-type Summary array{
 *     month: string,
 *     months: list<string>,
 *     currentMonth: bool,
 *     connection: Connection,
 *     budget: Budget,
 *     facts: Facts,
 *     attention: string,
 *     features: list<FeatureLine>,
 *     days: list<array{day: string, calls: int, costNano: int}>,
 *     journal: array{keepsTexts: bool, textDays: int, retentionDays: int},
 *     tryIt: array{feature: string, label: string, url: string}|null
 * }
 */
class SummaryAnswer
{
    /**
     * @param UsageMonths $months
     * @param MonthSummaryInterface $summaries
     * @param FeatureUsageInterface $featureUsage
     * @param DailyUsageInterface $dailyUsage
     * @param ConnectionAnswer $connection
     * @param BudgetAnswer $budget
     * @param FeatureLines $featureLines
     * @param AttentionRules $attention
     * @param JournalSettingsInterface $journal
     * @param ConnectionLinks $links
     */
    public function __construct(
        private readonly UsageMonths $months,
        private readonly MonthSummaryInterface $summaries,
        private readonly FeatureUsageInterface $featureUsage,
        private readonly DailyUsageInterface $dailyUsage,
        private readonly ConnectionAnswer $connection,
        private readonly BudgetAnswer $budget,
        private readonly FeatureLines $featureLines,
        private readonly AttentionRules $attention,
        private readonly JournalSettingsInterface $journal,
        private readonly ConnectionLinks $links
    ) {
    }

    /**
     * The page's summary of a month the page shows
     *
     * @param string $month `YYYY-MM`, one of UsageMonths::shown()
     * @return Summary
     * @throws InvalidDeclarationException When a provider's or a feature's declaration cannot be used
     * @throws LocalizedException When the stored figures, the journal or the providers' health cannot be read
     */
    public function forMonth(string $month): array
    {
        $figures = $this->summaries->forMonth($month);
        $current = $month === $this->months->current();
        $connection = $this->connection->now();
        $budget = $this->budget->of($figures);
        $days = [];
        foreach ($this->dailyUsage->forMonth($month) as $day) {
            $days[] = ['day' => $day->getDay(), 'calls' => $day->getCalls(), 'costNano' => $day->getCostNano()];
        }

        return [
            'month' => $month,
            'months' => $this->months->shown(),
            'currentMonth' => $current,
            'connection' => $connection,
            'budget' => $budget,
            'facts' => $this->facts($figures),
            'attention' => $this->attention->kindFor([
                'currentMonth' => $current,
                'budgetActive' => $budget['budgetNano'] !== null && !$budget['inactiveUnpriced'],
                'shareUsed' => $budget['shareUsed'],
                'warnsAt80' => $budget['warnsAt80'],
                'keyRefused' => $connection['refusedSince'] !== null,
            ]),
            'features' => $this->featureLines->of($this->featureUsage->forMonth($month)),
            'days' => $days,
            'journal' => [
                'keepsTexts' => $this->journal->keepsTexts(),
                'textDays' => $this->journal->textDays(),
                'retentionDays' => $this->journal->retentionDays(),
            ],
            'tryIt' => $this->links->tryIt(),
        ];
    }

    /**
     * The month's facts: requests, the failed ones and their share, tokens both ways, and the calls without a price
     *
     * @param MonthFigures $figures
     * @return Facts
     */
    private function facts(MonthFigures $figures): array
    {
        $calls = $figures->getCalls();

        return [
            'calls' => $calls,
            'failed' => $figures->getFailed(),
            'failedShare' => $calls > 0 ? $figures->getFailed() / $calls : 0.0,
            'inputTokens' => $figures->getInputTokens(),
            'outputTokens' => $figures->getOutputTokens(),
            'unpricedCalls' => $figures->getUnpriced(),
        ];
    }
}
