<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Health;

use Magento\Framework\Exception\LocalizedException;

/**
 * Where the providers that refused their stored key are kept: one row per refused provider, none for the others.
 */
interface ProviderHealthStoreInterface
{
    /**
     * When the provider first refused its key, in seconds since the Unix epoch; null when it is not refused
     *
     * @param string $providerCode
     * @return int|null
     * @throws LocalizedException when the store cannot be reached
     */
    public function refusedSince(string $providerCode): ?int;

    /**
     * Every refused provider with the moment it first refused its key, in seconds since the Unix epoch
     *
     * @return array<string, int> by provider code
     * @throws LocalizedException when the store cannot be reached
     */
    public function refused(): array;

    /**
     * Keep that the provider refused its key at a moment, unless it is kept as refused already
     *
     * @param string $providerCode
     * @param string $at the moment, UTC, `YYYY-MM-DD HH:MM:SS`
     * @return void
     * @throws LocalizedException when the store cannot be reached
     */
    public function markRefused(string $providerCode, string $at): void;

    /**
     * Forget that the provider refused its key; nothing happens when it is not refused
     *
     * @param string $providerCode
     * @return void
     * @throws LocalizedException when the store cannot be reached
     */
    public function clear(string $providerCode): void;
}
