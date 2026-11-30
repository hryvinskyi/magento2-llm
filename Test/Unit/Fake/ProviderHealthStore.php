<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Health\ProviderHealthStoreInterface;

/**
 * The providers' health in memory: a refusal is kept the way the table keeps it, the first moment winning, and
 * every write is written down. Throws what the test sets.
 */
class ProviderHealthStore implements ProviderHealthStoreInterface
{
    /**
     * @var array<string, string> the moment of each refused provider, UTC `YYYY-MM-DD HH:MM:SS`
     */
    public array $rows = [];

    /**
     * @var list<array{0: string, 1: string}> what each write was: `mark` or `clear`, and the provider
     */
    public array $writes = [];

    /**
     * @param \Throwable|null $failure what every method throws instead; nothing when null
     */
    public function __construct(
        public ?\Throwable $failure = null
    ) {
    }

    public function refusedSince(string $providerCode): ?int
    {
        $this->failIfAsked();
        if (!isset($this->rows[$providerCode])) {
            return null;
        }

        return self::seconds($this->rows[$providerCode]);
    }

    public function refused(): array
    {
        $this->failIfAsked();

        return array_map(static fn (string $at): int => self::seconds($at), $this->rows);
    }

    public function markRefused(string $providerCode, string $at): void
    {
        $this->failIfAsked();
        $this->writes[] = ['mark', $providerCode];
        $this->rows[$providerCode] ??= $at;
    }

    public function clear(string $providerCode): void
    {
        $this->failIfAsked();
        $this->writes[] = ['clear', $providerCode];
        unset($this->rows[$providerCode]);
    }

    private function failIfAsked(): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }

    private static function seconds(string $at): int
    {
        $seconds = strtotime($at . ' UTC');

        return $seconds === false ? 0 : $seconds;
    }
}
