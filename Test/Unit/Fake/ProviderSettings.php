<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;

/**
 * Provider settings held in memory, set by the test
 */
class ProviderSettings implements ProviderSettingsInterface
{
    /**
     * @var array<string, array{credential: string, endpoint: string, model: string, boundOrigin: string}>
     */
    private array $settings = [];

    /**
     * @var array<string, string> provider code => stronger model
     */
    private array $strongModels = [];

    /**
     * @var array<string, array<mixed>|null> provider code => stored manual price rows
     */
    private array $manualPriceRows = [];

    /**
     * Set one provider's stronger model
     *
     * @param string $providerCode
     * @param string $model
     * @return $this
     */
    public function setStrongModel(string $providerCode, string $model): self
    {
        $this->strongModels[$providerCode] = $model;

        return $this;
    }

    /**
     * Set one provider's stored manual price rows; null for a stored value that cannot be read as rows
     *
     * @param string $providerCode
     * @param array<mixed>|null $rows
     * @return $this
     */
    public function setManualPriceRows(string $providerCode, ?array $rows): self
    {
        $this->manualPriceRows[$providerCode] = $rows;

        return $this;
    }

    public function tierModel(string $providerCode, ModelTier $tier): string
    {
        return $tier === ModelTier::Stronger ? $this->strongModels[$providerCode] ?? '' : '';
    }

    public function manualPriceRows(string $providerCode): ?array
    {
        return array_key_exists($providerCode, $this->manualPriceRows) ? $this->manualPriceRows[$providerCode] : [];
    }

    /**
     * Set one provider's settings; what is not given is empty
     *
     * @param string $providerCode
     * @param string $credential
     * @param string $endpoint
     * @param string $model
     * @param string $boundOrigin
     * @return $this
     */
    public function set(
        string $providerCode,
        #[\SensitiveParameter] string $credential = '',
        string $endpoint = '',
        string $model = '',
        string $boundOrigin = ''
    ): self {
        $this->settings[$providerCode] = [
            'credential' => $credential,
            'endpoint' => $endpoint,
            'model' => $model,
            'boundOrigin' => $boundOrigin,
        ];

        return $this;
    }

    public function credential(string $providerCode): string
    {
        return $this->settings[$providerCode]['credential'] ?? '';
    }

    public function hasCredential(string $providerCode): bool
    {
        return $this->credential($providerCode) !== '';
    }

    public function endpoint(string $providerCode): string
    {
        return $this->settings[$providerCode]['endpoint'] ?? '';
    }

    public function model(string $providerCode): string
    {
        return $this->settings[$providerCode]['model'] ?? '';
    }

    public function boundOrigin(string $providerCode): string
    {
        return $this->settings[$providerCode]['boundOrigin'] ?? '';
    }
}
