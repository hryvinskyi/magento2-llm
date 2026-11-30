<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

/**
 * What makes a stored pair of decision thresholds usable: both are numbers and 0 ≤ no < yes ≤ 1.
 *
 * The same rule refuses a pair when it is saved and replaces one that is read: a value can reach the store
 * without the settings form (a deployment, a console command), and a decision must still have thresholds.
 */
class ThresholdRules
{
    public const DEFAULT_YES_AT = 0.85;
    public const DEFAULT_NO_AT = 0.15;

    /**
     * The pair as numbers, or null when it is not usable
     *
     * @param string $yesAt
     * @param string $noAt
     * @return array{yesAt: float, noAt: float}|null
     */
    public function pair(string $yesAt, string $noAt): ?array
    {
        $yes = $this->number($yesAt);
        $no = $this->number($noAt);
        if ($yes === null || $no === null || $no < 0.0 || $no >= $yes || $yes > 1.0) {
            return null;
        }

        return ['yesAt' => $yes, 'noAt' => $no];
    }

    /**
     * The pair as numbers, or the defaults when it is not usable
     *
     * @param string $yesAt
     * @param string $noAt
     * @return array{yesAt: float, noAt: float}
     */
    public function pairOrDefaults(string $yesAt, string $noAt): array
    {
        return $this->pair($yesAt, $noAt) ?? ['yesAt' => self::DEFAULT_YES_AT, 'noAt' => self::DEFAULT_NO_AT];
    }

    /**
     * A finite number written as a decimal, or null
     *
     * @param string $value
     * @return float|null
     */
    private function number(string $value): ?float
    {
        $value = trim($value);
        if (!is_numeric($value)) {
            return null;
        }
        $number = (float) $value;

        return is_finite($number) ? $number : null;
    }
}
