<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

/**
 * What the test's call listeners heard, in the order they heard it
 */
class HeardCalls
{
    /**
     * @var list<string> listener name and feature key
     */
    public array $calls = [];
}
