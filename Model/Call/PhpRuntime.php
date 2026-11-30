<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

/**
 * Reads PHP's server API each time it is asked.
 *
 * Never a constructor default: a compiled container would keep the value of the process that compiled it, a
 * console command, for every web request after.
 */
class PhpRuntime implements RuntimeInterface
{
    /**
     * @inheritDoc
     */
    public function isConsole(): bool
    {
        return PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
    }
}
