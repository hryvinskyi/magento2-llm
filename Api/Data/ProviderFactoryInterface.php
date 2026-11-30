<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Creates provider definitions; the provider registry builds every provider it holds through it
 *
 * @api
 */
interface ProviderFactoryInterface
{
    /**
     * A provider definition
     *
     * @param string $code
     * @param string $label
     * @param string $protocol
     * @param list<Ability> $abilities
     * @param string $defaultEndpoint
     * @param string $defaultModel
     * @param bool $requiresCredential
     * @param bool $requiresEndpoint
     * @return ProviderInterface
     * @throws InvalidDeclarationException when a value breaks the rules ProviderInterface states
     */
    public function create(
        string $code,
        string $label,
        string $protocol,
        array $abilities,
        string $defaultEndpoint,
        string $defaultModel,
        bool $requiresCredential,
        bool $requiresEndpoint
    ): ProviderInterface;
}
