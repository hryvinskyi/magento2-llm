<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Model\Settings\ModuleSettingsInterface;

/**
 * The module's settings held in memory, set by the test
 */
class ModuleSettings implements ModuleSettingsInterface
{
    /**
     * @param bool $enabled
     * @param array<string, string> $defaultProviders ability value => provider code
     * @param string $yesAt
     * @param string $noAt
     * @param string $timeout
     * @param string $maxOutputTokens
     */
    public function __construct(
        public bool $enabled = true,
        public array $defaultProviders = [],
        public string $yesAt = '0.85',
        public string $noAt = '0.15',
        public string $timeout = '',
        public string $maxOutputTokens = ''
    ) {
    }

    public function timeout(): string
    {
        return $this->timeout;
    }

    public function maxOutputTokens(): string
    {
        return $this->maxOutputTokens;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function defaultProvider(Ability $ability): string
    {
        return $this->defaultProviders[$ability->value] ?? '';
    }

    public function yesAt(): string
    {
        return $this->yesAt;
    }

    public function noAt(): string
    {
        return $this->noAt;
    }
}
