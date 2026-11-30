<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What a call to a model is about, in the consumer's words: a short label the call's journal line shows, such as
 * the name of a stored item or "Banner message · en → de".
 *
 * Valid by construction, by cleaning and never by refusing, since a subject often holds a name a visitor's browser
 * reported: invalid UTF-8 is replaced, every line break and other whitespace becomes one space, control and format
 * characters are removed, the ends are trimmed, and a subject longer than MAX_SUBJECT_CHARS characters is cut at a
 * character boundary and ends with SUBJECT_CUT_MARK. An empty subject stays empty.
 *
 * The subject is stored as plain text and printed escaped; it is never read as markup or as an instruction. Who
 * asked is not part of it: the core reads that itself, so a consumer cannot speak for someone else.
 *
 * @api
 */
interface CallContextInterface
{
    public const MAX_SUBJECT_CHARS = 120;
    public const SUBJECT_CUT_MARK = '…';

    /**
     * What the call is about, one clean line of at most MAX_SUBJECT_CHARS characters; empty when not said
     *
     * @return string
     */
    public function getSubject(): string;
}
