<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Data\ScopeType;
use Hryvinskyi\AdminSetupWizard\Api\ScopeTreeInterface;

/**
 * A store with the default scope alone
 */
class ScopeTree implements ScopeTreeInterface
{
    /**
     * @inheritDoc
     */
    public function forReach(ScopeType $reach): array
    {
        return [[
            'id' => self::DEFAULT_SCOPE,
            'type' => 'default',
            'name' => 'Default Config',
            'code' => '',
            'parent' => null,
        ]];
    }
}
