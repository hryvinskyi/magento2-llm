<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Psr\Log\AbstractLogger;

/**
 * Keeps every log line, its context written out as JSON
 */
class Logger extends AbstractLogger
{
    /**
     * @var list<string>
     */
    public array $lines = [];

    /**
     * @param mixed $level
     * @param string|\Stringable $message
     * @param array<mixed> $context
     * @return void
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->lines[] = (is_string($level) ? $level : 'level') . ' ' . $message . ' '
            . json_encode($context, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
