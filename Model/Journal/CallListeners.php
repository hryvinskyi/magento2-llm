<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Hryvinskyi\Llm\Api\CallListenerInterface;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Psr\Log\LoggerInterface;

/**
 * Tells every call listener of a call that ended, in the order they are declared.
 *
 * Modules add listeners to the `listeners` argument in their global `etc/di.xml`, each under a name of their own.
 * An item that does not implement CallListenerInterface fails when the pool is built. Each listener is told on its
 * own: whatever one throws is logged with its name and the next one is still told; nothing reaches the caller.
 */
class CallListeners
{
    /**
     * @var array<string, CallListenerInterface>
     */
    private readonly array $listeners;

    /**
     * @param LoggerInterface $logger
     * @param array<mixed> $listeners name => listener
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        array $listeners = []
    ) {
        $valid = [];
        foreach ($listeners as $name => $listener) {
            if (!$listener instanceof CallListenerInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf('The call listener "%s" does not implement CallListenerInterface.', $name)
                );
            }
            $valid[(string) $name] = $listener;
        }
        $this->listeners = $valid;
    }

    /**
     * Tell every listener of a call
     *
     * @param CallRecordInterface $call
     * @return void
     */
    public function notify(CallRecordInterface $call): void
    {
        foreach ($this->listeners as $name => $listener) {
            try {
                $listener->onCall($call);
            } catch (\Throwable $exception) {
                $this->logger->error(
                    sprintf('The AI call listener "%s" failed; the other listeners were still told.', $name),
                    ['feature' => $call->getFeatureKey(), 'exception' => $exception]
                );
            }
        }
    }
}
