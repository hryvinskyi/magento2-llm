<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;

/**
 * The limits of a call held in memory, set by the test; by default as high as a request allows, so a test that
 * does not look at them is not limited by them
 */
class CallLimits implements CallLimitsInterface
{
    /**
     * @param int $timeoutSeconds
     * @param int $outputCeiling
     */
    public function __construct(
        public int $timeoutSeconds = HttpRequestInterface::MAX_TOTAL_SECONDS,
        public int $outputCeiling = WritingRequestInterface::MAX_OUTPUT_TOKENS
    ) {
    }

    public function timeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }

    public function outputCeiling(): int
    {
        return $this->outputCeiling;
    }
}
