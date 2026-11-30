<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface as ProviderStatusDataInterface;

/**
 * What the settings screens and the connection test show about a provider: whether a credential is set, which
 * origin it belongs to, where a call would go, and why no connection is built.
 *
 * It answers the same rule a call is built by, at this moment, with the provider's own settings (no feature's
 * model override). It never returns the credential.
 *
 * @api
 */
interface ProviderStatusInterface
{
    /**
     * The status of the provider declared under a code
     *
     * A code no provider is declared under answers with the `unknown_provider` refusal, not an exception: a
     * stored code outlives the module that declared it.
     *
     * @param string $providerCode
     * @return ProviderStatusDataInterface
     */
    public function of(string $providerCode): ProviderStatusDataInterface;
}
