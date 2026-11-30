<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Journal\JournalSettingsInterface;

/**
 * The journal's settings held in memory, set by the test
 */
class JournalSettings implements JournalSettingsInterface
{
    /**
     * @param bool $keepTexts
     * @param int $textDays
     * @param int $retentionDays
     */
    public function __construct(
        public bool $keepTexts = false,
        public int $textDays = 7,
        public int $retentionDays = 90
    ) {
    }

    public function keepsTexts(): bool
    {
        return $this->keepTexts;
    }

    public function textDays(): int
    {
        return $this->textDays;
    }

    public function retentionDays(): int
    {
        return $this->retentionDays;
    }
}
