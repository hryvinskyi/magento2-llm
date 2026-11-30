<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Call\CallActorInterface;

/**
 * Whoever the test says is calling; it throws what the test sets instead
 */
class CallActor implements CallActorInterface
{
    /**
     * @param string $code
     * @param int|null $userId
     */
    public function __construct(
        public string $code = self::UNKNOWN,
        public ?int $userId = null
    ) {
    }

    /**
     * @var \Throwable|null
     */
    public ?\Throwable $failure = null;

    public function code(): string
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        return $this->code;
    }

    public function userId(): ?int
    {
        return $this->userId;
    }
}
