<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The two probabilities that turn an answer into a verdict.
 *
 * Valid by construction (built through ThresholdsFactoryInterface): 0 ≤ noAt < yesAt ≤ 1.
 *
 * @api
 */
interface ThresholdsInterface
{
    /**
     * A probability at or above this is a yes
     *
     * @return float
     */
    public function getYesAt(): float;

    /**
     * A probability at or below this is a no
     *
     * @return float
     */
    public function getNoAt(): float;

    /**
     * The verdict for a probability: yes at or above yesAt, no at or below noAt, uncertain between them.
     *
     * A missing probability, or one outside 0–1, is uncertain: an answer is never guessed.
     *
     * @param float|null $probability
     * @return Verdict
     */
    public function verdictOf(?float $probability): Verdict;
}
