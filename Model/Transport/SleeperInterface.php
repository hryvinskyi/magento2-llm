<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

/**
 * Waits before the transport's one retry
 */
interface SleeperInterface
{
    /**
     * Wait
     *
     * @param int $milliseconds
     * @return void
     */
    public function sleep(int $milliseconds): void;
}
