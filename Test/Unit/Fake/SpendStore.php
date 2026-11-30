<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Money\SpendNoticeStoreInterface;
use Hryvinskyi\Llm\Model\Money\SpendRetentionInterface;
use Hryvinskyi\Llm\Model\Money\SpendStoreInterface;

/**
 * The money of each month in memory, deciding a reservation and deleting what is old the way the tables do
 */
class SpendStore implements SpendStoreInterface, SpendNoticeStoreInterface, SpendRetentionInterface
{
    /**
     * @var array<string, int> month => spend
     */
    public array $spent = [];

    /**
     * @var array<int, array{month: string, amount: int, expiresAt: string}> id => reservation
     */
    public array $reservations = [];

    /**
     * @var list<array{month: string, amount: int, budget: int, now: string, expiresAt: string}>
     */
    public array $reserveCalls = [];

    /**
     * @var list<array{id: int|null, month: string, cost: int}>
     */
    public array $settleCalls = [];

    /**
     * @var list<string>
     */
    public array $retentionCalls = [];

    /**
     * @var array<string, string> month => when the warning was claimed
     */
    public array $warned = [];

    /**
     * @var array<string, string> month => when the used-up notice was claimed
     */
    public array $reached = [];

    /**
     * @var int
     */
    private int $nextId = 1;

    /**
     * @var bool whether reserving, settling and releasing throw, as when the tables cannot be reached
     */
    public bool $unreachable = false;

    public function reserve(string $month, int $amountNano, int $budgetNano, string $now, string $expiresAt): ?int
    {
        $this->failIfUnreachable();
        $this->reserveCalls[] = [
            'month' => $month,
            'amount' => $amountNano,
            'budget' => $budgetNano,
            'now' => $now,
            'expiresAt' => $expiresAt,
        ];
        if ($amountNano > $budgetNano - $this->spent($month) - $this->reserved($month, $now)) {
            return null;
        }
        $id = $this->nextId++;
        $this->reservations[$id] = ['month' => $month, 'amount' => $amountNano, 'expiresAt' => $expiresAt];

        return $id;
    }

    public function settle(?int $reservationId, string $month, int $costNano): int
    {
        $this->failIfUnreachable();
        $this->settleCalls[] = ['id' => $reservationId, 'month' => $month, 'cost' => $costNano];
        $this->spent[$month] = $this->spent($month) + $costNano;
        if ($reservationId !== null) {
            unset($this->reservations[$reservationId]);
        }

        return $this->spent[$month];
    }

    public function release(int $reservationId): void
    {
        $this->failIfUnreachable();
        unset($this->reservations[$reservationId]);
    }

    public function spent(string $month): int
    {
        return $this->spent[$month] ?? 0;
    }

    public function reserved(string $month, string $now): int
    {
        $total = 0;
        foreach ($this->reservations as $reservation) {
            if ($reservation['month'] === $month && $reservation['expiresAt'] > $now) {
                $total += $reservation['amount'];
            }
        }

        return $total;
    }

    public function claimWarning(string $month, string $at): bool
    {
        if (isset($this->warned[$month])) {
            return false;
        }
        $this->warned[$month] = $at;

        return true;
    }

    public function claimReached(string $month, string $at): bool
    {
        if (isset($this->reached[$month])) {
            return false;
        }
        $this->reached[$month] = $at;

        return true;
    }

    public function deleteReservationsExpiredBy(string $at, int $limit): int
    {
        $this->retentionCalls[] = sprintf('deleteReservationsExpiredBy %s %d', $at, $limit);
        $deleted = 0;
        foreach ($this->reservations as $id => $reservation) {
            if ($deleted < $limit && $reservation['expiresAt'] <= $at) {
                unset($this->reservations[$id]);
                $deleted++;
            }
        }

        return $deleted;
    }

    public function deleteMonthsBefore(string $month, int $limit): int
    {
        $this->retentionCalls[] = sprintf('deleteMonthsBefore %s %d', $month, $limit);
        $deleted = 0;
        foreach (array_keys($this->spent) as $stored) {
            if ($deleted < $limit && $stored < $month) {
                unset($this->spent[$stored]);
                $deleted++;
            }
        }

        return $deleted;
    }

    private function failIfUnreachable(): void
    {
        if ($this->unreachable) {
            throw new \RuntimeException('The test made the stored money unreachable.');
        }
    }
}
