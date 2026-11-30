<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ProviderFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Provider\Provider;

/**
 * Builds real provider definitions without the object manager
 */
class ProviderFactory implements ProviderFactoryInterface
{
    public function create(
        string $code,
        string $label,
        string $protocol,
        array $abilities,
        string $defaultEndpoint,
        string $defaultModel,
        bool $requiresCredential,
        bool $requiresEndpoint
    ): ProviderInterface {
        return new Provider(
            new EndpointRules(),
            $code,
            $label,
            $protocol,
            $abilities,
            $defaultEndpoint,
            $defaultModel,
            $requiresCredential,
            $requiresEndpoint
        );
    }
}
