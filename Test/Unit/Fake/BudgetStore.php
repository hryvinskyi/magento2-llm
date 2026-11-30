<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Budget\BudgetRetentionInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetStoreInterface;

/**
 * Daily counts held in memory, keyed by feature and day, with every call to it written down
 */
class BudgetStore implements BudgetStoreInterface, BudgetRetentionInterface
{
    /**
     * @var array<string, array<string, int>> feature key => day => attempts
     */
    public array $rows = [];

    /**
     * @var list<string>
     */
    public array $calls = [];

    public function openDay(string $featureKey, string $day): void
    {
        $this->calls[] = sprintf('openDay %s %s', $featureKey, $day);
        $this->rows[$featureKey][$day] ??= 0;
    }

    public function takeOne(string $featureKey, string $day, int $dailyLimit): bool
    {
        $this->calls[] = sprintf('takeOne %s %s %d', $featureKey, $day, $dailyLimit);
        if (!isset($this->rows[$featureKey][$day]) || $this->rows[$featureKey][$day] >= $dailyLimit) {
            return false;
        }
        $this->rows[$featureKey][$day]++;

        return true;
    }

    public function count(string $featureKey, string $day, int $attempts): void
    {
        $this->calls[] = sprintf('count %s %s %d', $featureKey, $day, $attempts);
        if (isset($this->rows[$featureKey][$day])) {
            $this->rows[$featureKey][$day] += $attempts;
        }
    }

    public function attempts(string $featureKey, string $day): int
    {
        return $this->rows[$featureKey][$day] ?? 0;
    }

    public function deleteDaysBefore(string $day, int $limit): int
    {
        $this->calls[] = sprintf('deleteDaysBefore %s %d', $day, $limit);
        $deleted = 0;
        foreach ($this->rows as $featureKey => $days) {
            foreach (array_keys($days) as $stored) {
                if ($deleted < $limit && $stored < $day) {
                    unset($this->rows[$featureKey][$stored]);
                    $deleted++;
                }
            }
        }

        return $deleted;
    }
}
