<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;

/**
 * The months the Usage page shows: the UTC month the module's clock is in, and the twelve before it, newest first
 *
 * A request names one of them as `YYYY-MM`, or none for the current one; any other value is refused. The page shows no
 * month the daily usage may already have purged, and none still to come.
 */
class UsageMonths
{
    /**
     * The reason a month the page does not show is refused with
     */
    public const REASON_MONTH = 'month';

    /**
     * How many months before the current one the page shows
     */
    public const MONTHS_BEFORE = 12;

    /**
     * @param MonthCalendar $months
     */
    public function __construct(
        private readonly MonthCalendar $months
    ) {
    }

    /**
     * The month the module's clock is in, `YYYY-MM`
     *
     * @return string
     */
    public function current(): string
    {
        return $this->months->currentMonth();
    }

    /**
     * Every month the page shows, newest first
     *
     * @return list<string>
     */
    public function shown(): array
    {
        $current = $this->current();
        $shown = [$current];
        for ($before = 1; $before <= self::MONTHS_BEFORE; $before++) {
            $shown[] = $this->months->monthsBefore($current, $before);
        }

        return $shown;
    }

    /**
     * The month a request names
     *
     * @param mixed $requested The `month` parameter as the request carried it
     * @return string
     * @throws InvalidWizardRequestException When it names a month the page does not show, or is not a month
     */
    public function requested(mixed $requested): string
    {
        if ($requested === null || $requested === '') {
            return $this->current();
        }
        if (is_string($requested) && in_array($requested, $this->shown(), true)) {
            return $requested;
        }

        throw new InvalidWizardRequestException(
            self::REASON_MONTH,
            sprintf('The usage page shows the current month and the %d before it.', self::MONTHS_BEFORE)
        );
    }
}
