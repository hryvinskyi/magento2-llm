<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Settings\DeploymentSettingsInterface;

/**
 * Deployment settings set by the test
 */
class DeploymentSettings implements DeploymentSettingsInterface
{
    public function __construct(
        public bool $privateAddresses = false
    ) {
    }

    public function allowsPrivateAddresses(): bool
    {
        return $this->privateAddresses;
    }
}
