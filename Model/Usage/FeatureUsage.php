<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;

/**
 * Each registered feature's month from the daily usage, a feature without calls with zeros. A feature counted in
 * the daily usage that is no longer registered (its module was removed) is not listed: the month's summary still
 * counts it.
 */
class FeatureUsage implements FeatureUsageInterface
{
    /**
     * @param FeatureRegistryInterface $features
     * @param UsageDayReaderInterface $usage
     * @param MonthCalendar $months
     * @param UtcCalendar $calendar
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly UsageDayReaderInterface $usage,
        private readonly MonthCalendar $months,
        private readonly UtcCalendar $calendar,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * @inheritDoc
     */
    public function forMonth(string $month): array
    {
        $start = $this->months->firstInstantOf($month);
        $end = $this->months->firstInstantAfter($month);
        $counted = $this->usage->byFeature($this->calendar->day($start), $this->calendar->day($end - 1));
        $lines = [];
        foreach ($this->features->all() as $key => $feature) {
            $totals = $counted[$key] ?? null;
            $lines[] = $this->figures->featureFigures(
                $key,
                $feature->getLabel(),
                $totals['calls'] ?? 0,
                $totals['failed'] ?? 0,
                $totals['input_tokens'] ?? 0,
                $totals['output_tokens'] ?? 0,
                $totals['cost_nano'] ?? 0,
                $totals['unpriced'] ?? 0
            );
        }

        return $lines;
    }
}
