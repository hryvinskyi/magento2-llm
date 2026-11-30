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
 * Whether a provider refused its stored key on a call, and since when.
 *
 * A refused provider is paused: no feature it serves sends anything until the refusal is cleared. It is cleared
 * when a key is saved for the provider, when a connection test with the saved key passes, and when a call to the
 * provider is answered. The first refusal is the one kept: a provider refused again keeps its first moment.
 */
interface ProviderHealthInterface
{
    /**
     * When the provider first refused its key, in UTC; null when it is not refused
     *
     * @param string $providerCode
     * @return \DateTimeImmutable|null
     * @throws LocalizedException when the health cannot be read
     */
    public function refusedSince(string $providerCode): ?\DateTimeImmutable;

    /**
     * Every refused provider with the moment it first refused its key, in UTC
     *
     * @return array<string, \DateTimeImmutable> by provider code
     * @throws LocalizedException when the health cannot be read
     */
    public function refusals(): array;

    /**
     * Keep that the provider refused its key now; a provider refused already keeps its first moment
     *
     * @param string $providerCode
     * @return void
     * @throws LocalizedException when the health cannot be written
     */
    public function markRefused(string $providerCode): void;

    /**
     * End the provider's pause; nothing happens when it is not refused
     *
     * @param string $providerCode
     * @return void
     * @throws LocalizedException when the health cannot be written
     */
    public function clear(string $providerCode): void;
}
