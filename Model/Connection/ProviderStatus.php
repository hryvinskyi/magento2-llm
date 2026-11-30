<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface as ProviderStatusDataInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;

/**
 * A provider's status, answered by the same resolver a call's connection is built by
 */
class ProviderStatus implements ProviderStatusInterface
{
    /**
     * @param ConnectionResolver $resolver
     */
    public function __construct(
        private readonly ConnectionResolver $resolver
    ) {
    }

    /**
     * @inheritDoc
     */
    public function of(string $providerCode): ProviderStatusDataInterface
    {
        return $this->resolver->status($providerCode);
    }
}
