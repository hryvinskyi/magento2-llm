<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

use stdClass;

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

    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        | JSON_PRESERVE_ZERO_FRACTION;

    /**
     * The text without the secrets
     *
     * @param string $text
     * @param array<array-key,string> $secrets
     * @return string
     */
    public function redact(string $text, #[\SensitiveParameter] array $secrets): string
    {
        return str_replace($this->needles($secrets), self::MARK, $text);
    }

    /**
     * Validate JSON and redact its scalar values and member names before encoding the document again.
     *
     * @param string $text
     * @param array<array-key,string> $secrets
     * @return string
     * @throws \JsonException
     */
    public function redactJson(string $text, #[\SensitiveParameter] array $secrets): string
    {
        $decoded = json_decode($text, false, flags: JSON_THROW_ON_ERROR);
        $needles = $this->needles($secrets);
        if ($needles === []) {
            return $text;
        }

        return json_encode($this->redactMembers($decoded, $needles), self::JSON_FLAGS);
    }

    /**
     * Redact members while keeping JSON arrays and objects distinct.
     *
     * @param mixed $value
     * @param list<string> $needles
     * @return mixed
     * @throws \JsonException
     */
    private function redactMembers(mixed $value, #[\SensitiveParameter] array $needles): mixed
    {
        if (is_string($value)) {
            return str_replace($needles, self::MARK, $value);
        }
        if (is_array($value)) {
            return array_map(fn (mixed $member): mixed => $this->redactMembers($member, $needles), $value);
        }
        if ($value instanceof stdClass) {
            $redacted = [];
            foreach (get_object_vars($value) as $key => $member) {
                $redacted[str_replace($needles, self::MARK, (string) $key)] = $this->redactMembers($member, $needles);
            }

            return (object) $redacted;
        }

        $encoded = json_encode($value, self::JSON_FLAGS);

        return str_replace($needles, self::MARK, $encoded) === $encoded ? $value : self::MARK;
    }

    /**
     * Find the raw and percent-encoded strings to replace, longest first.
     *
     * @param array<array-key,string> $secrets
     * @return list<string>
     */
    private function needles(#[\SensitiveParameter] array $secrets): array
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

        return array_map('strval', array_keys($needles));
    }
}
