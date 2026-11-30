<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;

/**
 * A writing adapter that answers from a script: each call takes the next entry, a result to return, a closure
 * that builds one from the request, or a throwable to throw. Every request it was handed is written down.
 */
class WritingProtocol implements WritingProtocolInterface
{
    /**
     * @var list<WritingRequestInterface>
     */
    public array $requests = [];

    /**
     * @param list<WritingResultInterface|\Throwable|\Closure(WritingRequestInterface): WritingResultInterface> $script
     */
    public function __construct(
        public array $script = []
    ) {
    }

    public function write(ConnectionInterface $connection, WritingRequestInterface $request): WritingResultInterface
    {
        $this->requests[] = $request;
        $next = array_shift($this->script);
        if ($next === null) {
            throw new \LogicException('The scripted writing adapter has no answer left.');
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next instanceof \Closure ? $next($request) : $next;
    }
}
