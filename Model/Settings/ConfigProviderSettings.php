<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\SerializerInterface;

/**
 * Reads a provider's settings from the store configuration, default scope, at the paths ProviderPaths publishes.
 *
 * The credential arrives here already in clear: the module that ships a provider declares the credential's
 * backend model on its path in its own `config.xml`, so the platform decrypts a stored value and leaves a value
 * that comes from an environment variable as it is. A deployment may provide the bound origin the same way.
 *
 * A tier's model is read from the provider field the tier maps to; a tier mapped to none takes the default model.
 * The manual prices are stored as the platform's serialized array field stores rows: a JSON document. A deployment
 * may give the rows as an array instead.
 */
class ConfigProviderSettings implements ProviderSettingsInterface
{
    /**
     * The provider field that names each tier's model, by the tier's value; a tier not listed has none
     */
    private const TIER_FIELDS = [ModelTier::Stronger->value => ProviderPaths::STRONG_MODEL];

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param ProviderPaths $paths
     * @param SerializerInterface $serializer the one the platform's serialized array field writes with
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly ProviderPaths $paths,
        private readonly SerializerInterface $serializer
    ) {
    }

    /**
     * @inheritDoc
     */
    public function credential(string $providerCode): string
    {
        return $this->read($providerCode, ProviderPaths::CREDENTIAL);
    }

    /**
     * @inheritDoc
     */
    public function hasCredential(string $providerCode): bool
    {
        return $this->read($providerCode, ProviderPaths::CREDENTIAL) !== '';
    }

    /**
     * @inheritDoc
     */
    public function endpoint(string $providerCode): string
    {
        return trim($this->read($providerCode, ProviderPaths::ENDPOINT));
    }

    /**
     * @inheritDoc
     */
    public function model(string $providerCode): string
    {
        return trim($this->read($providerCode, ProviderPaths::MODEL));
    }

    /**
     * @inheritDoc
     */
    public function boundOrigin(string $providerCode): string
    {
        return trim($this->read($providerCode, ProviderPaths::CREDENTIAL_ORIGIN));
    }

    /**
     * @inheritDoc
     */
    public function tierModel(string $providerCode, ModelTier $tier): string
    {
        $field = self::TIER_FIELDS[$tier->value] ?? null;

        return $field === null ? '' : trim($this->read($providerCode, $field));
    }

    /**
     * @inheritDoc
     */
    public function manualPriceRows(string $providerCode): ?array
    {
        $stored = $this->scopeConfig->getValue($this->paths->path($providerCode, ProviderPaths::MANUAL_PRICES));
        if (is_array($stored)) {
            return $stored;
        }
        if ($stored === null || $stored === '' || $stored === false) {
            return [];
        }
        if (!is_string($stored)) {
            return null;
        }
        try {
            $rows = $this->serializer->unserialize($stored);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return is_array($rows) ? $rows : null;
    }

    /**
     * One setting as a string; empty when it is not set or not a scalar
     *
     * @param string $providerCode
     * @param string $field
     * @return string
     */
    private function read(string $providerCode, string $field): string
    {
        $value = $this->scopeConfig->getValue($this->paths->path($providerCode, $field));

        return is_scalar($value) ? (string) $value : '';
    }
}
