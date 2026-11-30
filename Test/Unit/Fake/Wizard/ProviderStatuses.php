<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake\Wizard;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface as ProviderStatusDataInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Data\ProviderStatus;

/**
 * Provider statuses set by the test; a provider the test did not set has no key
 */
class ProviderStatuses implements ProviderStatusInterface
{
    /**
     * @var array<string, ProviderStatusDataInterface>
     */
    private array $statuses = [];

    /**
     * Set whether a provider's key is set and why a call cannot be built, if it cannot
     *
     * @param string $providerCode
     * @param bool $credentialSet
     * @param ConnectionRefusal|null $refusal
     * @return $this
     */
    public function set(string $providerCode, bool $credentialSet, ?ConnectionRefusal $refusal = null): self
    {
        $this->statuses[$providerCode] = new ProviderStatus($credentialSet, '', '', $refusal);

        return $this;
    }

    /**
     * @inheritDoc
     */
    public function of(string $providerCode): ProviderStatusDataInterface
    {
        return $this->statuses[$providerCode]
            ?? new ProviderStatus(false, '', '', ConnectionRefusal::NoCredential);
    }
}
