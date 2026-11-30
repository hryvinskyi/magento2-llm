<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Health;

use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\MomentFactoryInterface;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;

/**
 * The providers' health over its store: a refusal is kept at the moment of the module's clock, in UTC.
 */
class ProviderHealth implements ProviderHealthInterface
{
    /**
     * @param ProviderHealthStoreInterface $store
     * @param ClockInterface $clock
     * @param UtcCalendar $calendar
     * @param MomentFactoryInterface $moments
     */
    public function __construct(
        private readonly ProviderHealthStoreInterface $store,
        private readonly ClockInterface $clock,
        private readonly UtcCalendar $calendar,
        private readonly MomentFactoryInterface $moments
    ) {
    }

    /**
     * @inheritDoc
     */
    public function refusedSince(string $providerCode): ?\DateTimeImmutable
    {
        $since = $this->store->refusedSince($providerCode);

        return $since === null ? null : $this->moments->create($since);
    }

    /**
     * @inheritDoc
     */
    public function refusals(): array
    {
        $refusals = [];
        foreach ($this->store->refused() as $providerCode => $since) {
            $refusals[$providerCode] = $this->moments->create($since);
        }

        return $refusals;
    }

    /**
     * @inheritDoc
     */
    public function markRefused(string $providerCode): void
    {
        $this->store->markRefused($providerCode, $this->calendar->dateTime($this->clock->now()));
    }

    /**
     * @inheritDoc
     */
    public function clear(string $providerCode): void
    {
        $this->store->clear($providerCode);
    }
}
