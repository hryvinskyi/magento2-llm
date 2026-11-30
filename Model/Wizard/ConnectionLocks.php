<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Data\ScopeType;
use Hryvinskyi\AdminSetupWizard\Api\ScopeTreeInterface;
use Hryvinskyi\AdminSetupWizard\Api\SettingLocksInterface;

/**
 * Which of the connection's settings the configuration page would not let a person change at the default scope —
 * fixed by the deployment configuration (its files or the environment), or hidden by the page's visibility rule —
 * the only scope the AI module's settings exist at.
 *
 * A credential path is asked about by presence alone: the value a fixed credential reads as is the key itself, so it
 * is never returned for one.
 */
class ConnectionLocks
{
    /**
     * @param SettingLocksInterface $locks
     * @param ScopeTreeInterface $scopes
     */
    public function __construct(
        private readonly SettingLocksInterface $locks,
        private readonly ScopeTreeInterface $scopes
    ) {
    }

    /**
     * The paths among those given that cannot be changed
     *
     * @param list<string> $paths
     * @return list<string> In the order given
     */
    public function fixedAmong(array $paths): array
    {
        $fixed = $this->read($paths);

        return array_values(array_filter($paths, static fn (string $path): bool => isset($fixed[$path])));
    }

    /**
     * The value the store reads for each path that cannot be changed; never asked for a credential's path
     *
     * @param list<string> $paths
     * @return array<string, string|null> Keyed by the fixed paths alone; null when the value is not text
     */
    public function valuesOf(array $paths): array
    {
        $values = [];
        foreach ($this->read($paths) as $path => $lock) {
            $values[$path] = $lock['value'];
        }

        return $values;
    }

    /**
     * The locks of the paths at the default scope
     *
     * @param list<string> $paths
     * @return array<string, array{message: string, value: string|null}>
     */
    private function read(array $paths): array
    {
        if ($paths === []) {
            return [];
        }
        $locks = $this->locks->read($paths, $this->scopes->forReach(ScopeType::Default));
        $atDefault = [];
        foreach ($locks as $path => $byScope) {
            $lock = $byScope[ScopeTreeInterface::DEFAULT_SCOPE] ?? null;
            if ($lock !== null) {
                $atDefault[$path] = $lock;
            }
        }

        return $atDefault;
    }
}
