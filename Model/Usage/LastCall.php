<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Data\Outcome;

/**
 * The newest call a provider was sent: when, and how it ended; built through UsageFiguresFactoryInterface
 */
class LastCall
{
    /**
     * @param string $createdAt
     * @param Outcome $outcome
     */
    public function __construct(
        private readonly string $createdAt,
        private readonly Outcome $outcome
    ) {
    }

    /**
     * When its line was written, UTC `YYYY-MM-DD HH:MM:SS`
     *
     * @return string
     */
    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    /**
     * How the call ended
     *
     * @return Outcome
     */
    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }
}
