<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Usage\UsageDayReaderInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayRetentionInterface;
use Hryvinskyi\Llm\Model\Usage\UsageDayStoreInterface;

/**
 * The daily usage held in memory, summed the way the table sums it; it throws when the test says it is unreachable
 *
 * @phpstan-import-type UsageTotals from UsageDayReaderInterface
 */
class UsageDays implements UsageDayStoreInterface, UsageDayReaderInterface, UsageDayRetentionInterface
{
    /**
     * @var array<string, array<string, UsageTotals>> day => feature => counts
     */
    public array $days = [];

    /**
     * @var \Throwable|null
     */
    public ?\Throwable $failure = null;

    public function add(
        string $day,
        string $featureKey,
        bool $failed,
        int $inputTokens,
        int $outputTokens,
        ?int $costNano,
        bool $costEstimated
    ): void {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $row = $this->days[$day][$featureKey] ?? self::zero();
        $this->days[$day][$featureKey] = [
            'calls' => $row['calls'] + 1,
            'failed' => $row['failed'] + (int) $failed,
            'input_tokens' => $row['input_tokens'] + $inputTokens,
            'output_tokens' => $row['output_tokens'] + $outputTokens,
            'cost_nano' => $row['cost_nano'] + ($costNano ?? 0),
            'unpriced' => $row['unpriced'] + (int) ($costNano === null),
            'estimated' => $row['estimated'] + (int) ($costNano !== null && $costEstimated),
        ];
    }

    public function totals(string $fromDay, string $toDay, string $featureKey = ''): array
    {
        $sum = self::zero();
        foreach ($this->days as $day => $features) {
            foreach ($features as $feature => $row) {
                if ($day >= $fromDay && $day <= $toDay && ($featureKey === '' || $featureKey === $feature)) {
                    $sum = self::plus($sum, $row);
                }
            }
        }

        return $sum;
    }

    public function byFeature(string $fromDay, string $toDay): array
    {
        $grouped = [];
        foreach ($this->days as $day => $features) {
            foreach ($features as $feature => $row) {
                if ($day >= $fromDay && $day <= $toDay) {
                    $grouped[$feature] = self::plus($grouped[$feature] ?? self::zero(), $row);
                }
            }
        }

        return $grouped;
    }

    public function byDay(string $fromDay, string $toDay): array
    {
        $grouped = [];
        foreach ($this->days as $day => $features) {
            foreach ($features as $row) {
                if ($day >= $fromDay && $day <= $toDay) {
                    $grouped[$day] = self::plus($grouped[$day] ?? self::zero(), $row);
                }
            }
        }

        return $grouped;
    }

    public function deleteDaysBefore(string $day, int $limit): int
    {
        $deleted = 0;
        foreach (array_keys($this->days) as $stored) {
            if ($stored < $day) {
                $deleted += count($this->days[$stored]);
                unset($this->days[$stored]);
            }
        }

        return $deleted;
    }

    /**
     * @return UsageTotals
     */
    private static function zero(): array
    {
        return [
            'calls' => 0,
            'failed' => 0,
            'input_tokens' => 0,
            'output_tokens' => 0,
            'cost_nano' => 0,
            'unpriced' => 0,
            'estimated' => 0,
        ];
    }

    /**
     * @param UsageTotals $a
     * @param UsageTotals $b
     * @return UsageTotals
     */
    private static function plus(array $a, array $b): array
    {
        return [
            'calls' => $a['calls'] + $b['calls'],
            'failed' => $a['failed'] + $b['failed'],
            'input_tokens' => $a['input_tokens'] + $b['input_tokens'],
            'output_tokens' => $a['output_tokens'] + $b['output_tokens'],
            'cost_nano' => $a['cost_nano'] + $b['cost_nano'],
            'unpriced' => $a['unpriced'] + $b['unpriced'],
            'estimated' => $a['estimated'] + $b['estimated'],
        ];
    }
}
