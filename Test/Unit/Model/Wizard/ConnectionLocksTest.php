<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\ScopeTreeInterface;
use Hryvinskyi\AdminSetupWizard\Api\SettingLocksInterface;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLocks;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\ScopeTree;
use Hryvinskyi\Llm\Test\Unit\Fake\Wizard\SettingLocks;
use PHPUnit\Framework\TestCase;

/**
 * The connection's locks are the default scope's: the paths that cannot be changed there, in the order asked, and
 * the values they read as; a lock at another scope does not count, and nothing is asked for no paths
 */
class ConnectionLocksTest extends TestCase
{
    public function testTheFixedPathsAreListedInTheOrderAskedWithTheirValues(): void
    {
        $locks = new ConnectionLocks(
            new SettingLocks(['b/b/b' => 'fixed', 'c/c/c' => null]),
            new ScopeTree()
        );

        self::assertSame(['c/c/c', 'b/b/b'], $locks->fixedAmong(['a/a/a', 'c/c/c', 'b/b/b']));
        self::assertSame(['b/b/b' => 'fixed', 'c/c/c' => null], $locks->valuesOf(['a/a/a', 'b/b/b', 'c/c/c']));
    }

    public function testALockAtAnotherScopeDoesNotCount(): void
    {
        $atWebsite = new class implements SettingLocksInterface {
            public function read(array $paths, array $scopes): array
            {
                $lock = ['message' => 'Fixed.', 'value' => 'x'];

                return ['a/a/a' => [ScopeTreeInterface::WEBSITE_PREFIX . '1' => $lock]];
            }
        };

        self::assertSame([], (new ConnectionLocks($atWebsite, new ScopeTree()))->fixedAmong(['a/a/a']));
    }

    public function testNoPathsAskNothing(): void
    {
        $settingLocks = new SettingLocks(['a/a/a' => 'fixed']);

        self::assertSame([], (new ConnectionLocks($settingLocks, new ScopeTree()))->fixedAmong([]));
        self::assertSame([], $settingLocks->asked);
    }
}
