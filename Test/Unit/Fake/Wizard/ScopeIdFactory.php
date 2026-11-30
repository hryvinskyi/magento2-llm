<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Data\ScopeIdInterface;
use Hryvinskyi\AdminSetupWizard\Api\ScopeIdFactoryInterface;
use Hryvinskyi\AdminSetupWizard\Model\Scope\ScopeId;

/**
 * Builds real scope ids without the object manager
 */
class ScopeIdFactory implements ScopeIdFactoryInterface
{
    /**
     * @inheritDoc
     */
    public function create(string $scopeId): ScopeIdInterface
    {
        return new ScopeId($scopeId);
    }
}
