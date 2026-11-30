<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Budget\BudgetInterface;

/**
 * A daily limit that writes down every reservation and every added count, refuses when the test says so and
 * throws what the test sets
 */
class Budget implements BudgetInterface
{
    /**
     * @var list<array{0: string, 1: int}> feature key and daily limit of each reservation
     */
    public array $reserved = [];

    /**
     * @var list<array{0: string, 1: int}> feature key and attempts of each add()
     */
    public array $added = [];

    /**
     * @param bool $allows what reserve() answers
     * @param \Throwable|null $reserveFailure what reserve() throws instead
     * @param \Throwable|null $addFailure what add() throws instead
     */
    public function __construct(
        public bool $allows = true,
        public ?\Throwable $reserveFailure = null,
        public ?\Throwable $addFailure = null
    ) {
    }

    public function reserve(string $featureKey, int $dailyLimit): bool
    {
        if ($this->reserveFailure !== null) {
            throw $this->reserveFailure;
        }
        $this->reserved[] = [$featureKey, $dailyLimit];

        return $this->allows;
    }

    public function add(string $featureKey, int $attempts): void
    {
        if ($this->addFailure !== null) {
            throw $this->addFailure;
        }
        $this->added[] = [$featureKey, $attempts];
    }

    public function usedToday(string $featureKey): int
    {
        return count($this->reserved);
    }
}
