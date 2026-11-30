<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

use Hryvinskyi\Llm\Api\Data\CallContextInterface;

/**
 * What a call is about, its subject cleaned on construction; built through CallContextFactoryInterface.
 *
 * The cleaning runs in this order: invalid UTF-8 is replaced, every run of whitespace (line breaks, tabs, Unicode
 * spaces and separators) becomes one space, control, format, private-use and surrogate characters are removed,
 * runs of spaces left behind become one, the ends are trimmed, and a subject still longer than the limit is cut.
 */
class CallContext implements CallContextInterface
{
    /**
     * @var string
     */
    private readonly string $subject;

    /**
     * @param string $subject
     */
    public function __construct(string $subject)
    {
        $this->subject = $this->cleaned($subject);
    }

    /**
     * @inheritDoc
     */
    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * One clean line of at most MAX_SUBJECT_CHARS characters
     *
     * @param string $subject
     * @return string
     */
    private function cleaned(string $subject): string
    {
        $text = mb_scrub($subject, 'UTF-8');
        $text = preg_replace('/[\s\p{Z}]+/u', ' ', $text) ?? '';
        $text = preg_replace('/[\p{Cc}\p{Cf}\p{Co}\p{Cs}]+/u', '', $text) ?? '';
        $text = trim(preg_replace('/ {2,}/', ' ', $text) ?? '');
        if (mb_strlen($text, 'UTF-8') <= self::MAX_SUBJECT_CHARS) {
            return $text;
        }
        $kept = self::MAX_SUBJECT_CHARS - mb_strlen(self::SUBJECT_CUT_MARK, 'UTF-8');

        return rtrim(mb_substr($text, 0, $kept, 'UTF-8')) . self::SUBJECT_CUT_MARK;
    }
}
