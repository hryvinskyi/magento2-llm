<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\ScopeTreeInterface;
use Hryvinskyi\AdminSetupWizard\Api\SettingLocksInterface;

/**
 * Settings the deployment fixes at the default scope, set by the test; records every list of paths it is asked about
 */
class SettingLocks implements SettingLocksInterface
{
    /**
     * Every list of paths asked about, in order
     *
     * @var list<list<string>>
     */
    public array $asked = [];

    /**
     * @param array<string, string|null> $fixed The value each fixed path reads as, keyed by path
     */
    public function __construct(
        private readonly array $fixed = []
    ) {
    }

    /**
     * @inheritDoc
     */
    public function read(array $paths, array $scopes): array
    {
        $this->asked[] = $paths;
        $locks = [];
        foreach ($paths as $path) {
            if (array_key_exists($path, $this->fixed)) {
                $locks[$path] = [
                    ScopeTreeInterface::DEFAULT_SCOPE => [
                        'message' => 'Set by the deployment configuration.',
                        'value' => $this->fixed[$path],
                    ],
                ];
            }
        }

        return $locks;
    }
}
