<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\Outcome;

/**
 * Keeps a reason a protocol adapter named only when it is a code: what does not match Outcome::REASON_PATTERN (a
 * sentence, a status line, anything an endpoint may have written) is dropped, and the outcome stands without it
 */
class ReasonGrammar
{
    /**
     * The reason when it is a code; empty otherwise
     *
     * @param string $reason
     * @return string
     */
    public function codeOrEmpty(string $reason): string
    {
        return preg_match(Outcome::REASON_PATTERN, $reason) === 1 ? $reason : '';
    }
}
