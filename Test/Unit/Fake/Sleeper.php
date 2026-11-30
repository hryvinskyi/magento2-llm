<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Transport\SleeperInterface;

/**
 * Records every wait instead of waiting
 */
class Sleeper implements SleeperInterface
{
    /**
     * @var list<int>
     */
    public array $waits = [];

    public function sleep(int $milliseconds): void
    {
        $this->waits[] = $milliseconds;
    }
}
