<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

/**
 * How many input tokens a request is counted as before the provider has said: one token for every three bytes of
 * what is sent, rounded up.
 *
 * What is sent is the instructions, the input and the schema's JSON of a writing request, and the prompt's text of a
 * decision. Most tokenizers give English about four bytes a token and other languages fewer, so three bytes errs
 * high for most text: a reservation made from this estimate refuses a call a little early rather than a little
 * late. The estimate is also the cost of a call that timed out before the provider reported its usage.
 */
class TokenEstimate
{
    /**
     * Bytes counted as one token
     */
    public const BYTES_PER_TOKEN = 3;

    /**
     * The estimated input tokens of the texts sent together
     *
     * @param list<string> $texts
     * @return int 0 or more
     */
    public function tokensOf(array $texts): int
    {
        $bytes = 0;
        foreach ($texts as $text) {
            $bytes += strlen($text);
        }

        return intdiv($bytes + self::BYTES_PER_TOKEN - 1, self::BYTES_PER_TOKEN);
    }
}
