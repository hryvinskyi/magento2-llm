<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

/**
 * The configuration paths this module publishes for a provider's settings, all in the default scope.
 *
 * For the provider with code `<code>`, the module that ships the provider declares these as fields of its group
 * `provider_<code>`:
 * - `hryvinskyi_llm/provider_<code>/credential`, `…/endpoint` and `…/model` (the default model);
 * - `…/strong_model`: the model a feature on the stronger tier asks for; empty for none, and the feature then asks
 *   for the default model;
 * - `…/manual_prices`: the merchant's prices of models the provider's catalogue does not price, as the platform's
 *   serialized array field value (rows of `model`, `price_in` and `price_out`, in US dollars per million tokens),
 *   with the frontend model `Hryvinskyi\Llm\Block\Adminhtml\Form\Field\ManualPrices` and the backend model
 *   `Hryvinskyi\Llm\Model\Config\Backend\ManualPrices`.
 * `…/credential_origin` is written only by the credential's backend model. This module alone reads them, whether
 * or not a field is declared: a path with no value reads as empty.
 */
class ProviderPaths
{
    public const SECTION = 'hryvinskyi_llm';
    public const GROUP_PREFIX = 'provider_';
    public const CREDENTIAL = 'credential';
    public const ENDPOINT = 'endpoint';
    public const MODEL = 'model';
    public const STRONG_MODEL = 'strong_model';
    public const MANUAL_PRICES = 'manual_prices';
    public const CREDENTIAL_ORIGIN = 'credential_origin';

    /**
     * A path of one of the provider's fields, with the provider code captured
     */
    private const FIELD_PATH_PATTERN = '#^hryvinskyi_llm/provider_([a-z][a-z0-9_]{0,31})/[a-z0-9_]+$#D';

    /**
     * The path of one of a provider's settings
     *
     * @param string $providerCode
     * @param string $field one of CREDENTIAL, ENDPOINT, MODEL, STRONG_MODEL, MANUAL_PRICES, CREDENTIAL_ORIGIN
     * @return string
     */
    public function path(string $providerCode, string $field): string
    {
        return self::SECTION . '/' . self::GROUP_PREFIX . $providerCode . '/' . $field;
    }

    /**
     * The provider code a path belongs to; null when the path is not one of a provider's
     *
     * @param string $path
     * @return string|null
     */
    public function providerCodeOf(string $path): ?string
    {
        return preg_match(self::FIELD_PATH_PATTERN, $path, $matches) === 1 ? $matches[1] : null;
    }
}
