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
 * Creates provider presentations
 *
 * @api
 */
interface ProviderPresentationFactoryInterface
{
    /**
     * A presentation
     *
     * @param string $description source phrase
     * @param string $icon a Material Symbols name
     * @param string $keyHint a placeholder for the key field
     * @param string $consoleHint source phrase
     * @param int $sortOrder
     * @return ProviderPresentationInterface
     * @throws InvalidDeclarationException when the icon or the key hint breaks its rule
     */
    public function create(
        string $description = '',
        string $icon = ProviderPresentationInterface::DEFAULT_ICON,
        string $keyHint = '',
        string $consoleHint = '',
        int $sortOrder = 0
    ): ProviderPresentationInterface;
}
