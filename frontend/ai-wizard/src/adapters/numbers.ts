/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The reader of a whole number the server sends (a token count, a price in billionths, a daily limit): a finite
 * number with no fraction, 0 or more, within the range a number holds exactly. Anything else stops the parse with a
 * contract error naming its path.
 */
import { ContractError, finite } from '@hryvinskyi/admin-setup-wizard';

export function wholeNumber(value: unknown, path: string): number {
    const number = finite(value, path);
    if (!Number.isSafeInteger(number) || number < 0) {
        throw new ContractError(path, 'a whole number, 0 or more');
    }

    return number;
}
