<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Health;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The providers' health as the admin screens show it: which declared providers refused their key, since when, and
 * the reason the next call to one of them ends with.
 *
 * A refused provider's next call sends nothing and ends `not_configured` with the reason `credential_refused`. A
 * row of a provider no module declares any more is left out.
 */
class ProviderHealthView
{
    /**
     * @param ProviderHealthInterface $health
     * @param ProviderRegistryInterface $providers
     */
    public function __construct(
        private readonly ProviderHealthInterface $health,
        private readonly ProviderRegistryInterface $providers
    ) {
    }

    /**
     * Every declared provider that refused its key, with the first refusal and the reason of its next call
     *
     * The moment is in UTC; the reason is the one the provider's next call ends with.
     *
     * @return array<string, array{since: \DateTimeImmutable, reason: string}> by provider code
     * @throws LocalizedException when the health cannot be read
     */
    public function refused(): array
    {
        $refused = [];
        foreach ($this->health->refusals() as $providerCode => $since) {
            if ($this->providers->has($providerCode)) {
                $refused[$providerCode] = ['since' => $since, 'reason' => CoreReasonInterface::CREDENTIAL_REFUSED];
            }
        }

        return $refused;
    }

    /**
     * When the provider first refused its key (UTC); null when it is not refused
     *
     * @param string $providerCode
     * @return \DateTimeImmutable|null
     * @throws LocalizedException when the health cannot be read
     */
    public function refusedSince(string $providerCode): ?\DateTimeImmutable
    {
        return $this->health->refusedSince($providerCode);
    }

    /**
     * The reason the provider's next call ends with because of its health
     *
     * `credential_refused` while the provider is refused; empty when it is not.
     *
     * @param string $providerCode
     * @return string
     * @throws LocalizedException when the health cannot be read
     */
    public function nextCallReason(string $providerCode): string
    {
        return $this->health->refusedSince($providerCode) === null ? '' : CoreReasonInterface::CREDENTIAL_REFUSED;
    }
}
