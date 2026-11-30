<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What a probability means under a pair of thresholds.
 *
 * Uncertain is the answer whenever the probability lies between the thresholds, is missing or cannot be read:
 * an answer is never guessed.
 *
 * @api
 */
enum Verdict: string
{
    case Yes = 'yes';
    case No = 'no';
    case Uncertain = 'uncertain';
}
