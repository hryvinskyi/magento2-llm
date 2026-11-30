<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\ModelTier;

/**
 * Reads a provider's settings as this store holds them, whatever stores them.
 *
 * Every value but the manual price rows is a string, empty when nothing is set. The credential is returned only by
 * credential(), for the connection; everything else that needs to know about it asks hasCredential().
 */
interface ProviderSettingsInterface
{
    /**
     * The stored credential, in clear; empty when none is set
     *
     * @param string $providerCode
     * @return string
     */
    public function credential(string $providerCode): string;

    /**
     * Whether a credential is stored
     *
     * @param string $providerCode
     * @return bool
     */
    public function hasCredential(string $providerCode): bool;

    /**
     * The endpoint setting; empty for the provider's declared default
     *
     * @param string $providerCode
     * @return string
     */
    public function endpoint(string $providerCode): string;

    /**
     * The model setting; empty for the provider's declared default
     *
     * @param string $providerCode
     * @return string
     */
    public function model(string $providerCode): string;

    /**
     * The origin the stored credential was saved for; empty when it has none
     *
     * @param string $providerCode
     * @return string
     */
    public function boundOrigin(string $providerCode): string;

    /**
     * The model the provider's settings name for a tier
     *
     * Empty when they name none: the tier then takes the provider's default model.
     *
     * @param string $providerCode
     * @param ModelTier $tier
     * @return string
     */
    public function tierModel(string $providerCode, ModelTier $tier): string;

    /**
     * The stored manual price rows, as stored and not yet checked
     *
     * Empty when none is stored; null when the stored value cannot be read as rows.
     *
     * @param string $providerCode
     * @return array<mixed>|null
     */
    public function manualPriceRows(string $providerCode): ?array;
}
