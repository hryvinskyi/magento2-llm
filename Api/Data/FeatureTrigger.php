<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What makes a feature run.
 *
 * - `button`: a person presses a button in the admin and waits for the answer;
 * - `background`: it runs on a schedule, with nobody waiting.
 *
 * @api
 */
enum FeatureTrigger: string
{
    case Button = 'button';
    case Background = 'background';
}
