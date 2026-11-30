<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Which of a provider's models a feature asks for when its setting names no provider.
 *
 * - `default`: the provider's model setting, else the model the provider's module declares;
 * - `stronger`: the provider's stronger-model setting when it is set, else the same model as `default`.
 *
 * A tier names no model itself: the provider's own settings say what each tier is, so a feature on a tier follows
 * the ability's default provider when the merchant switches it, instead of keeping a model of the old provider.
 *
 * @api
 */
enum ModelTier: string
{
    case Default = 'default';
    case Stronger = 'stronger';
}
