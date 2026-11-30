<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ProviderStatusFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Data\ProviderStatus;

/**
 * Builds real provider statuses without the object manager
 */
class ProviderStatusFactory implements ProviderStatusFactoryInterface
{
    public function create(
        bool $credentialSet,
        string $boundOrigin,
        string $endpointOrigin,
        ?ConnectionRefusal $refusal = null
    ): ProviderStatusInterface {
        return new ProviderStatus($credentialSet, $boundOrigin, $endpointOrigin, $refusal);
    }
}
