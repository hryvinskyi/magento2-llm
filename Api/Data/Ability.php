<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * What a language model is asked to do.
 *
 * A decision answers typed questions about a text with probabilities; a writing answers instructions and an
 * input with a text, or with JSON checked against a schema. A conversation continues a transcript
 * with text and optional tool calls.
 *
 * @api
 */
enum Ability: string
{
    case Decision = 'decision';
    case Writing = 'writing';
    case Conversation = 'conversation';
}
