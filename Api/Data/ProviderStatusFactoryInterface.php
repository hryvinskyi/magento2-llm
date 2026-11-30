<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Creates provider statuses
 *
 * @api
 */
interface ProviderStatusFactoryInterface
{
    /**
     * A provider's status
     *
     * @param bool $credentialSet
     * @param string $boundOrigin empty when the credential has none
     * @param string $endpointOrigin empty when there is no valid endpoint
     * @param ConnectionRefusal|null $refusal null when a connection is built
     * @return ProviderStatusInterface
     */
    public function create(
        bool $credentialSet,
        string $boundOrigin,
        string $endpointOrigin,
        ?ConnectionRefusal $refusal = null
    ): ProviderStatusInterface;
}
