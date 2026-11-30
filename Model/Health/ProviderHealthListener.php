<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Health;

use Hryvinskyi\Llm\Api\CallListenerInterface;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Psr\Log\LoggerInterface;

/**
 * The call listener that pauses a provider whose key is refused, and ends the pause when a call is answered.
 *
 * - A call that failed with the reason `unauthorized` marks its provider refused; a provider refused already keeps
 *   the moment of its first refusal.
 * - An answered call clears its provider: another process may have marked it in the meantime, and an answer proves
 *   the key works.
 * - Every other call changes nothing: a timeout, a rate limit or a server error says nothing about the key.
 * Only calls reach a listener, never a connection test. A failed write never fails a call: whatever is thrown is
 * logged as critical and swallowed.
 */
class ProviderHealthListener implements CallListenerInterface
{
    /**
     * @param ProviderHealthInterface $health
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ProviderHealthInterface $health,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function onCall(CallRecordInterface $call): void
    {
        $providerCode = $call->getProviderCode();
        if ($providerCode === '') {
            return;
        }
        try {
            if ($call->getOutcome()->isAnswered()) {
                $this->health->clear($providerCode);

                return;
            }
            if ($this->refusesTheKey($call)) {
                $this->health->markRefused($providerCode);
            }
        } catch (\Throwable $exception) {
            $this->logger->critical(
                'The AI provider health could not be updated after a call; the call itself was not affected.',
                [
                    'feature' => $call->getFeatureKey(),
                    'provider' => $providerCode,
                    'outcome' => $call->getOutcome()->value,
                    'exception' => $exception,
                ]
            );
        }
    }

    /**
     * Whether the call failed because the provider refused the key
     *
     * @param CallRecordInterface $call
     * @return bool
     */
    private function refusesTheKey(CallRecordInterface $call): bool
    {
        return $call->getOutcome() === Outcome::Failed
            && $call->getReason() === ProtocolReasonInterface::UNAUTHORIZED;
    }
}
