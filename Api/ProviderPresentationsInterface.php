<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * How the settings screens show each provider, as its module declared it.
 *
 * A provider module declares the presentation as `presentation` inside its provider's item of the provider
 * registry's `providers` argument: `description` (a source phrase, one line), `icon` (a Material Symbols name),
 * `key_hint` (a short placeholder for the key field, such as a key's usual prefix; never a real key),
 * `console_hint` (a source phrase saying where a key is made) and `sort_order` (an integer), each optional.
 *
 * @api
 */
interface ProviderPresentationsInterface
{
    /**
     * The presentation of the provider declared under a code
     *
     * A provider declared without one, and a code no provider is declared under (a stored code outlives the
     * module that declared it), get the fallback: an empty description, the icon
     * ProviderPresentationInterface::DEFAULT_ICON, empty hints and sort order 0.
     *
     * @param string $providerCode
     * @return ProviderPresentationInterface
     * @throws InvalidDeclarationException when a provider's presentation is declared wrong
     */
    public function of(string $providerCode): ProviderPresentationInterface;
}
