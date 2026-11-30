<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The shape of a question in a decision: answered yes or no, or by choosing one of several options.
 *
 * @api
 */
enum QuestionKind: string
{
    case YesNo = 'yes_no';
    case Choice = 'choice';
}
