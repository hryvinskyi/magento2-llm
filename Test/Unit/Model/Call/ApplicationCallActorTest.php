<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Call;

use Hryvinskyi\Llm\Model\Call\AdminUserInterface;
use Hryvinskyi\Llm\Model\Call\ApplicationCallActor;
use Hryvinskyi\Llm\Model\Call\CallActorInterface;
use Hryvinskyi\Llm\Model\Call\PhpRuntime;
use Hryvinskyi\Llm\Model\Call\RuntimeInterface;
use Magento\Framework\App\State;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

/**
 * Who is calling, read from the application's area, the way the process started and the admin session
 */
class ApplicationCallActorTest extends TestCase
{
    public function testAnAdminRequestWithASignedInUserIsThatAdmin(): void
    {
        $actor = $this->actor('adminhtml', false, 42);

        self::assertSame(CallActorInterface::ADMIN, $actor->code());
        self::assertSame(42, $actor->userId());
    }

    public function testAnAdminRequestWithoutAUserIsAnAdminWithoutAnId(): void
    {
        $actor = $this->actor('adminhtml', false, null);

        self::assertSame(CallActorInterface::ADMIN, $actor->code());
        self::assertNull($actor->userId());
    }

    public function testTheCronAreaIsCron(): void
    {
        $actor = $this->actor('crontab', true, 42);

        self::assertSame(CallActorInterface::CRON, $actor->code());
        self::assertNull($actor->userId(), 'Cron never asks the admin session.');
    }

    public function testAConsoleCommandIsCliWhateverAreaItSet(): void
    {
        self::assertSame(CallActorInterface::CLI, $this->actor(null, true, 42)->code());
        self::assertSame(CallActorInterface::CLI, $this->actor('adminhtml', true, 42)->code());
        self::assertNull($this->actor('adminhtml', true, 42)->userId());
    }

    public function testAnyOtherWebRequestIsNobodyNamed(): void
    {
        self::assertSame(CallActorInterface::UNKNOWN, $this->actor('global', false, 42)->code());
        self::assertSame(CallActorInterface::UNKNOWN, $this->actor(null, false, 42)->code());
        self::assertNull($this->actor('global', false, 42)->userId());
    }

    public function testAStateThatReportsNoAreaAsNullIsNoArea(): void
    {
        $scope = new class implements ScopeInterface {
            public function getCurrentScope(): string
            {
                return 'global';
            }

            /**
             * @param string $scope
             * @return void
             */
            public function setCurrentScope($scope): void
            {
            }
        };
        $state = new class ($scope) extends State {
            /**
             * @return string|null
             */
            public function getAreaCode()
            {
                return null;
            }
        };
        $runtime = new class implements RuntimeInterface {
            public function isConsole(): bool
            {
                return false;
            }
        };
        $adminUser = new class implements AdminUserInterface {
            public function id(): int
            {
                return 1;
            }
        };

        $actor = new ApplicationCallActor($state, $adminUser, $runtime);

        self::assertSame(CallActorInterface::UNKNOWN, $actor->code());
        self::assertNull($actor->userId());
    }

    public function testTheProcessIsReadEachTimeAndThisOneIsAConsole(): void
    {
        self::assertTrue((new PhpRuntime())->isConsole());
    }

    /**
     * The actor over an area (null for none set), a process kind and the admin session's user id
     *
     * @param string|null $area
     * @param bool $console
     * @param int|null $userId
     * @return ApplicationCallActor
     */
    private function actor(?string $area, bool $console, ?int $userId): ApplicationCallActor
    {
        $adminUser = new class ($userId) implements AdminUserInterface {
            public function __construct(private readonly ?int $userId)
            {
            }

            public function id(): ?int
            {
                return $this->userId;
            }
        };
        $runtime = new class ($console) implements RuntimeInterface {
            public function __construct(private readonly bool $console)
            {
            }

            public function isConsole(): bool
            {
                return $this->console;
            }
        };

        return new ApplicationCallActor(self::stateIn($area), $adminUser, $runtime);
    }

    /**
     * An application state that reports the area given; null reports none set
     *
     * @param string|null $area
     * @return State
     */
    private static function stateIn(?string $area): State
    {
        $scope = new class implements ScopeInterface {
            public function getCurrentScope(): string
            {
                return 'global';
            }

            /**
             * @param string $scope
             * @return void
             */
            public function setCurrentScope($scope): void
            {
            }
        };

        return new class ($scope, $area) extends State {
            public function __construct(ScopeInterface $configScope, private readonly ?string $area)
            {
                parent::__construct($configScope);
            }

            public function getAreaCode(): string
            {
                if ($this->area === null) {
                    throw new LocalizedException(new Phrase('Area code is not set'));
                }

                return $this->area;
            }
        };
    }
}
