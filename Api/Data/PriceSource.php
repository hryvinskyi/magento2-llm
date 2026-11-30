<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Where a price comes from.
 *
 * - `catalogue`: the price list the provider's module declares, as of its date;
 * - `manual`: a price the merchant entered for a model that price list does not price.
 *
 * @api
 */
enum PriceSource: string
{
    case Catalogue = 'catalogue';
    case Manual = 'manual';
}
