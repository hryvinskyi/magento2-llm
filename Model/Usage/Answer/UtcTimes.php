<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

/**
 * Writes the moments the Usage page's answers carry as ISO 8601 in UTC, `YYYY-MM-DDTHH:MM:SSZ`, so the browser reads
 * every one the same way whatever the time zone of PHP, the database or the admin user
 */
class UtcTimes
{
    /**
     * How the journal and the read side write a UTC moment
     */
    private const STORED_PATTERN = '/^([0-9]{4}-[0-9]{2}-[0-9]{2}) ([0-9]{2}:[0-9]{2}:[0-9]{2})$/D';

    /**
     * A moment as the journal stored it, `YYYY-MM-DD HH:MM:SS` in UTC
     *
     * A value of another shape is returned as it is: the journal writes no other.
     *
     * @param string $stored
     * @return string
     */
    public function ofStored(string $stored): string
    {
        return preg_match(self::STORED_PATTERN, $stored, $parts) === 1
            ? $parts[1] . 'T' . $parts[2] . 'Z'
            : $stored;
    }

    /**
     * A moment of any time zone
     *
     * @param \DateTimeImmutable $moment
     * @return string
     */
    public function ofMoment(\DateTimeImmutable $moment): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', $moment->getTimestamp());
    }

    /**
     * A moment that may be missing
     *
     * @param \DateTimeImmutable|null $moment
     * @return string|null
     */
    public function ofOptional(?\DateTimeImmutable $moment): ?string
    {
        return $moment === null ? null : $this->ofMoment($moment);
    }
}
