<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Journal\CallRetentionInterface;

/**
 * A journal of a given number of old lines with texts and old lines, each batch written down
 */
class CallRetention implements CallRetentionInterface
{
    /**
     * @var list<string>
     */
    public array $calls = [];

    /**
     * @param int $linesWithTexts old lines that still hold a text
     * @param int $oldLines old lines
     */
    public function __construct(
        public int $linesWithTexts = 0,
        public int $oldLines = 0
    ) {
    }

    public function clearTextsBefore(string $before, int $limit): int
    {
        $this->calls[] = sprintf('clearTextsBefore %s %d', $before, $limit);
        $cleared = min($limit, $this->linesWithTexts);
        $this->linesWithTexts -= $cleared;

        return $cleared;
    }

    public function deleteBefore(string $before, int $limit): int
    {
        $this->calls[] = sprintf('deleteBefore %s %d', $before, $limit);
        $deleted = min($limit, $this->oldLines);
        $this->oldLines -= $deleted;

        return $deleted;
    }
}
