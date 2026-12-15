<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\Ability;
use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Reads the module's own settings from the store configuration, default scope.
 *
 * An ability's default provider lives at `hryvinskyi_llm/<ability>/provider`, the thresholds at
 * `hryvinskyi_llm/decision/yes_at` and `…/no_at`, the limits of a call at `hryvinskyi_llm/limits/timeout` and
 * `…/max_output_tokens`.
 */
class ConfigModuleSettings implements ModuleSettingsInterface
{
    public const PATH_ENABLED = 'hryvinskyi_llm/general/enabled';
    public const PATH_YES_AT = 'hryvinskyi_llm/decision/yes_at';
    public const PATH_NO_AT = 'hryvinskyi_llm/decision/no_at';
    public const PATH_TIMEOUT = 'hryvinskyi_llm/limits/timeout';
    public const PATH_MAX_OUTPUT_TOKENS = 'hryvinskyi_llm/limits/max_output_tokens';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_ENABLED);
    }

    /**
     * @inheritDoc
     */
    public function defaultProvider(Ability $ability): string
    {
        $path = match ($ability) {
            Ability::Decision => 'hryvinskyi_llm/decision/provider',
            Ability::Writing => 'hryvinskyi_llm/writing/provider',
            Ability::Conversation => 'hryvinskyi_llm/conversation/provider',
        };

        return trim($this->read($path));
    }

    /**
     * @inheritDoc
     */
    public function yesAt(): string
    {
        return $this->read(self::PATH_YES_AT);
    }

    /**
     * @inheritDoc
     */
    public function noAt(): string
    {
        return $this->read(self::PATH_NO_AT);
    }

    /**
     * @inheritDoc
     */
    public function timeout(): string
    {
        return trim($this->read(self::PATH_TIMEOUT));
    }

    /**
     * @inheritDoc
     */
    public function maxOutputTokens(): string
    {
        return trim($this->read(self::PATH_MAX_OUTPUT_TOKENS));
    }

    /**
     * One setting as a string; empty when it is not set or not a scalar
     *
     * @param string $path
     * @return string
     */
    private function read(string $path): string
    {
        $value = $this->scopeConfig->getValue($path);

        return is_scalar($value) ? (string) $value : '';
    }
}
