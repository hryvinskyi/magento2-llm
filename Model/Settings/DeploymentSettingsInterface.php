<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

/**
 * The module's settings that only whoever deploys the store can change: no admin form reaches them
 */
interface DeploymentSettingsInterface
{
    /**
     * Whether the transport may connect to an address in a private network range
     *
     * @return bool
     */
    public function allowsPrivateAddresses(): bool;
}
