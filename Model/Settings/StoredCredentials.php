<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\ProviderRegistryInterface;

/**
 * The credentials stored for the declared providers, for the redactor alone.
 *
 * What the module writes about a call (a journal line) is redacted with every one of them, so a text that quotes
 * a credential loses it whichever provider served the call, and nothing that describes a call has to carry one.
 * Nothing is kept between reads.
 */
class StoredCredentials
{
    /**
     * @param ProviderRegistryInterface $providers
     * @param ProviderSettingsInterface $providerSettings
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderSettingsInterface $providerSettings
    ) {
    }

    /**
     * Every stored credential of a declared provider, in clear; none when none is stored
     *
     * @return list<string>
     */
    public function all(): array
    {
        $credentials = [];
        foreach (array_keys($this->providers->all()) as $providerCode) {
            $credential = $this->providerSettings->credential($providerCode);
            if ($credential !== '') {
                $credentials[] = $credential;
            }
        }

        return $credentials;
    }
}
