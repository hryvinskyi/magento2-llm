<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Reads the journal's settings from the store configuration, default scope, under `hryvinskyi_llm/journal/`.
 *
 * Defensive: texts are kept only when the flag is set (the module ships it set); a number of days that is not a
 * whole number within its range (a value written by hand or deployed from a file) reads as its default. Texts never
 * outlive their line: the text days read as at most the retention days.
 */
class JournalSettings implements JournalSettingsInterface
{
    public const PATH_KEEP_TEXTS = 'hryvinskyi_llm/journal/keep_texts';
    public const PATH_TEXT_DAYS = 'hryvinskyi_llm/journal/text_days';
    public const PATH_RETENTION_DAYS = 'hryvinskyi_llm/journal/retention_days';
    public const DEFAULT_TEXT_DAYS = 90;
    public const MAX_TEXT_DAYS = 90;
    public const DEFAULT_RETENTION_DAYS = 90;
    public const MAX_RETENTION_DAYS = 730;

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @inheritDoc
     */
    public function keepsTexts(): bool
    {
        return $this->scopeConfig->isSetFlag(self::PATH_KEEP_TEXTS);
    }

    /**
     * @inheritDoc
     */
    public function textDays(): int
    {
        return min(
            $this->days(self::PATH_TEXT_DAYS, self::MAX_TEXT_DAYS, self::DEFAULT_TEXT_DAYS),
            $this->retentionDays()
        );
    }

    /**
     * @inheritDoc
     */
    public function retentionDays(): int
    {
        return $this->days(self::PATH_RETENTION_DAYS, self::MAX_RETENTION_DAYS, self::DEFAULT_RETENTION_DAYS);
    }

    /**
     * A stored number of days from 1 to a maximum; the default otherwise
     *
     * @param string $path
     * @param int $max
     * @param int $default
     * @return int
     */
    private function days(string $path, int $max, int $default): int
    {
        $value = $this->scopeConfig->getValue($path);
        $text = is_scalar($value) ? trim((string) $value) : '';
        if (preg_match('/^[0-9]{1,4}$/D', $text) !== 1) {
            return $default;
        }
        $days = (int) $text;

        return $days >= 1 && $days <= $max ? $days : $default;
    }
}
