<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

/**
 * How the running PHP process was started
 */
interface RuntimeInterface
{
    /**
     * Whether the process runs from the command line (a console command or a cron run) rather than a web request
     *
     * @return bool
     */
    public function isConsole(): bool;
}
