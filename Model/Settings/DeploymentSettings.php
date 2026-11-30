<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Magento\Framework\App\DeploymentConfig;

/**
 * Reads the module's deployment settings from `app/etc/env.php`.
 *
 * `hryvinskyi_llm/allow_private_addresses` lets the transport connect to private network ranges (a model served
 * inside the company network). It is off unless set to a true value there: an admin who can type an endpoint
 * must not be able to aim the server at the internal network.
 */
class DeploymentSettings implements DeploymentSettingsInterface
{
    public const ALLOW_PRIVATE_ADDRESSES = 'hryvinskyi_llm/allow_private_addresses';

    /**
     * @param DeploymentConfig $deploymentConfig
     */
    public function __construct(
        private readonly DeploymentConfig $deploymentConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function allowsPrivateAddresses(): bool
    {
        $value = $this->deploymentConfig->get(self::ALLOW_PRIVATE_ADDRESSES);

        return is_scalar($value) && filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
