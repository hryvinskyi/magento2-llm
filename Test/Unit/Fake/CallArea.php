<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Model\Area\CallAreaInterface;

/**
 * An area that refuses when the test names a forbidden one, and counts how often it was asked
 */
class CallArea implements CallAreaInterface
{
    /**
     * @var int
     */
    public int $checks = 0;

    /**
     * @param string|null $forbiddenArea the area to refuse; null allows the call
     */
    public function __construct(
        public ?string $forbiddenArea = null
    ) {
    }

    public function assertAllowed(): void
    {
        $this->checks++;
        if ($this->forbiddenArea !== null) {
            throw new ForbiddenAreaException($this->forbiddenArea);
        }
    }
}
