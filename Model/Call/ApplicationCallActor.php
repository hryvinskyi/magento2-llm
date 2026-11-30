<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;

/**
 * Who is calling, from the application's area at the moment of the call and the way the process was started:
 * - the cron area is `cron`;
 * - any other process started from the command line is `cli`, whatever area a console command set;
 * - an admin web request is `admin`, with the signed-in admin user's id;
 * - anything else is nobody the application can name.
 */
class ApplicationCallActor implements CallActorInterface
{
    /**
     * @param State $appState
     * @param AdminUserInterface $adminUser
     * @param RuntimeInterface $runtime
     */
    public function __construct(
        private readonly State $appState,
        private readonly AdminUserInterface $adminUser,
        private readonly RuntimeInterface $runtime
    ) {
    }

    /**
     * @inheritDoc
     */
    public function code(): string
    {
        if ($this->isArea(Area::AREA_CRONTAB)) {
            return self::CRON;
        }
        if ($this->runtime->isConsole()) {
            return self::CLI;
        }

        return $this->isArea(Area::AREA_ADMINHTML) ? self::ADMIN : self::UNKNOWN;
    }

    /**
     * @inheritDoc
     */
    public function userId(): ?int
    {
        return $this->code() === self::ADMIN ? $this->adminUser->id() : null;
    }

    /**
     * Whether the application is in an area now
     *
     * Never when it reports none, by throwing or (as a test application's state does) by answering null.
     *
     * @param string $area
     * @return bool
     */
    private function isArea(string $area): bool
    {
        try {
            return $this->appState->getAreaCode() === $area;
        } catch (LocalizedException) {
            return false;
        }
    }
}
