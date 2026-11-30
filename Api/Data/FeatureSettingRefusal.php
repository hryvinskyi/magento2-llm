<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Why a feature setting is not saved, checked in this order:
 * - `unknown_feature`: no feature is registered under the key;
 * - `provider`: no provider is declared under the code, or it cannot serve the feature's ability (itself, or for a
 *   decision feature by estimate);
 * - `model`: the model is not 1–128 letters, digits, `.`, `_`, `:`, `/` or `-`;
 * - `model_without_provider`: a model is set while the provider is the ability's default, which can change under
 *   it;
 * - `daily_limit`: the daily limit is outside 0…1 000 000.
 *
 * @api
 */
enum FeatureSettingRefusal: string
{
    case UnknownFeature = 'unknown_feature';
    case Provider = 'provider';
    case Model = 'model';
    case ModelWithoutProvider = 'model_without_provider';
    case DailyLimit = 'daily_limit';
}
