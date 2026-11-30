<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;

/**
 * A decision adapter that answers from a script: each call takes the next entry, a result to return, a closure
 * that builds one from the request, or a throwable to throw. Every request it was handed is written down.
 *
 * @phpstan-type Step DecisionResultInterface|\Throwable|\Closure(DecisionRequestInterface):DecisionResultInterface
 */
class DecisionProtocol implements DecisionProtocolInterface
{
    /**
     * @var list<DecisionRequestInterface>
     */
    public array $requests = [];

    /**
     * @var list<ConnectionInterface>
     */
    public array $connections = [];

    /**
     * @param list<Step> $script
     */
    public function __construct(
        public array $script = []
    ) {
    }

    public function decide(
        ConnectionInterface $connection,
        DecisionRequestInterface $request,
        ThresholdsInterface $thresholds
    ): DecisionResultInterface {
        $this->requests[] = $request;
        $this->connections[] = $connection;
        $next = array_shift($this->script);
        if ($next === null) {
            throw new \LogicException('The scripted decision adapter has no answer left.');
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next instanceof \Closure ? $next($request) : $next;
    }
}
