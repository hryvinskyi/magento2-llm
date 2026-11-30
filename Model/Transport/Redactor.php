<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

/**
 * Takes secrets out of a text before it goes into a log line, an exception message or a stored value.
 *
 * Every secret is replaced wherever it occurs, written as it is and percent-encoded (an HTTP client's error text
 * may quote an address). A secret shorter than MIN_LENGTH characters is not searched for: a two-letter header
 * value would shred the text and hide nothing. Longer secrets are replaced first, so a secret that contains
 * another is taken out whole.
 */
class Redactor
{
    public const MIN_LENGTH = 4;
    public const MARK = '[redacted]';

    /**
     * The text without the secrets
     *
     * @param string $text
     * @param array<array-key,string> $secrets
     * @return string
     */
    public function redact(string $text, #[\SensitiveParameter] array $secrets): string
    {
        $needles = [];
        foreach ($secrets as $secret) {
            if (strlen($secret) < self::MIN_LENGTH) {
                continue;
            }
            $needles[$secret] = strlen($secret);
            $encoded = rawurlencode($secret);
            $needles[$encoded] = strlen($encoded);
        }
        arsort($needles);

        return str_replace(array_map('strval', array_keys($needles)), self::MARK, $text);
    }
}
