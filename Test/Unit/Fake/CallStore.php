<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Model\Journal\CallStoreInterface;

/**
 * Journal lines held in memory; throws on append when the test says so
 */
class CallStore implements CallStoreInterface
{
    /**
     * @var list<array{call: CallRecordInterface, createdAt: string}>
     */
    public array $lines = [];

    /**
     * @param \Throwable|null $failure what append() throws; nothing when null
     */
    public function __construct(
        public ?\Throwable $failure = null
    ) {
    }

    public function append(CallRecordInterface $call, string $createdAt): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->lines[] = ['call' => $call, 'createdAt' => $createdAt];
    }
}
