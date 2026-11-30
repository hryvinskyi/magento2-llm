<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Price;

/**
 * Why manual prices are not saved, checked in this order:
 * - `too_many_rows`: more than ManualPriceRules::MAX_ROWS rows that are not empty;
 * - `model_id`: a row's model id is not a model name;
 * - `both_prices`: a row has a model id but not both prices;
 * - `price`: a price is not a decimal of up to three decimals, 0 or more;
 * - `price_too_high`: a price is above ManualPriceRules::MAX_DOLLARS_PER_MILLION;
 * - `duplicate`: a model id is given in an earlier row;
 * - `catalogue_priced`: the provider's catalogue prices the model under that id or an alias.
 */
enum ManualPriceRefusal: string
{
    case TooManyRows = 'too_many_rows';
    case ModelId = 'model_id';
    case BothPrices = 'both_prices';
    case Price = 'price';
    case PriceTooHigh = 'price_too_high';
    case Duplicate = 'duplicate';
    case CataloguePriced = 'catalogue_priced';
}
