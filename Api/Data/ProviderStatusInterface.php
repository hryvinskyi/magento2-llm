<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Whether a provider can be called with this store's settings, and why not: the connection rule's answer without
 * the connection.
 *
 * It says whether a credential is set, never what it is. An origin is `scheme://host[:port]`; an empty string
 * means there is none.
 *
 * @api
 */
interface ProviderStatusInterface
{
    /**
     * Whether a credential is stored for the provider
     *
     * @return bool
     */
    public function isCredentialSet(): bool;

    /**
     * The origin the stored credential was saved for; empty when it has none
     *
     * @return string
     */
    public function getBoundOrigin(): string;

    /**
     * The origin of the endpoint a call would go to; empty when there is no valid endpoint
     *
     * @return string
     */
    public function getEndpointOrigin(): string;

    /**
     * Why no connection is built; null when one is
     *
     * @return ConnectionRefusal|null
     */
    public function getRefusal(): ?ConnectionRefusal;

    /**
     * Whether a connection is built
     *
     * @return bool
     */
    public function isUsable(): bool;
}
