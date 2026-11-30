<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Protocol;

use Hryvinskyi\Llm\Api\Protocol\TokenCountsInterface;

/**
 * Keeps a reported token count only when it is an integer the call journal can hold, and keeps a sum within it
 */
class TokenCounts implements TokenCountsInterface
{
    /**
     * @inheritDoc
     */
    public function read(mixed $value): int
    {
        return is_int($value) && $value >= 0 && $value <= self::MAX ? $value : 0;
    }

    /**
     * @inheritDoc
     */
    public function sum(array $values): int
    {
        $sum = 0;
        foreach ($values as $value) {
            $sum = min(self::MAX, $sum + $this->read($value));
        }

        return $sum;
    }
}
