<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Money;

/**
 * What happens when the month's money budget is used up.
 *
 * - `pause`: a priced call reserves its most likely cost before it is sent, and one that does not fit what is left
 *   of the budget is not sent; the features wait for the next month;
 * - `warn`: nothing is reserved and nothing is stopped; the cost is added after each call and the admin is told
 *   when the budget is used up.
 * Either way the per-feature daily limits still apply.
 */
enum AtLimitPolicy: string
{
    case Pause = 'pause';
    case Warn = 'warn';

    /**
     * Whether a priced call reserves its cost before it is sent, and is refused when it does not fit
     *
     * @return bool
     */
    public function reserves(): bool
    {
        return $this === self::Pause;
    }
}
