<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;

/**
 * The limits of a call, read from the module's settings and checked.
 *
 * A stored value counts only when it is a whole number written in digits within its range; anything else — a
 * hand-edited `0`, `-5`, `999` or `abc` — reads as the default, so a call never goes out without a bound.
 */
class CallLimits implements CallLimitsInterface
{
    /**
     * A whole number written in digits, short enough to read without overflow
     */
    private const DIGITS_PATTERN = '/^[0-9]{1,9}$/D';

    /**
     * @param ModuleSettingsInterface $moduleSettings
     */
    public function __construct(
        private readonly ModuleSettingsInterface $moduleSettings
    ) {
    }

    /**
     * @inheritDoc
     */
    public function timeoutSeconds(): int
    {
        return $this->within(
            $this->moduleSettings->timeout(),
            HttpRequestInterface::MAX_TOTAL_SECONDS,
            self::DEFAULT_TIMEOUT_SECONDS
        );
    }

    /**
     * @inheritDoc
     */
    public function outputCeiling(): int
    {
        return $this->within(
            $this->moduleSettings->maxOutputTokens(),
            WritingRequestInterface::MAX_OUTPUT_TOKENS,
            self::DEFAULT_OUTPUT_CEILING
        );
    }

    /**
     * A stored value as a number from 1 to the maximum; the default when it is not one
     *
     * @param string $stored
     * @param int $maximum
     * @param int $default
     * @return int
     */
    private function within(string $stored, int $maximum, int $default): int
    {
        if (preg_match(self::DIGITS_PATTERN, $stored) !== 1) {
            return $default;
        }
        $value = (int) $stored;

        return $value >= 1 && $value <= $maximum ? $value : $default;
    }
}
