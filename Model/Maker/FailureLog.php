<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Settings\StoredCredentials;
use Hryvinskyi\Llm\Model\Transport\Redactor;
use Psr\Log\LoggerInterface;

/**
 * Writes a failure the makers caught into the log as critical, without a credential.
 *
 * The exception object itself is never handed to the logger: its message, its trace and the arguments in the
 * trace may quote the credential of the connection. The line carries the exception's class, where it was thrown
 * and its message after the redactor took out the connection's credential and every stored one. When the stored
 * credentials cannot be read, the message is left out: a line without it is better than one that may hold a key.
 * Logging never throws.
 */
class FailureLog
{
    /**
     * @param LoggerInterface $logger
     * @param Redactor $redactor
     * @param StoredCredentials $credentials
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Redactor $redactor,
        private readonly StoredCredentials $credentials
    ) {
    }

    /**
     * Log a caught failure of a call
     *
     * @param string $message what happened, in plain English
     * @param string $featureKey
     * @param \Throwable $exception
     * @param ConnectionInterface|null $connection the connection of the call, once there is one
     * @return void
     */
    public function log(
        string $message,
        string $featureKey,
        \Throwable $exception,
        ?ConnectionInterface $connection = null
    ): void {
        try {
            $this->logger->critical($message, [
                'feature' => $featureKey,
                'provider' => $connection?->getProvider()->getCode() ?? '',
                'exception_class' => get_class($exception),
                'exception_at' => $exception->getFile() . ':' . $exception->getLine(),
                'exception_message' => $this->redactedMessage($exception, $connection),
            ]);
        } catch (\Throwable) {
            return;
        }
    }

    /**
     * The exception's message without any credential; empty when the credentials cannot be read
     *
     * @param \Throwable $exception
     * @param ConnectionInterface|null $connection
     * @return string
     */
    private function redactedMessage(\Throwable $exception, ?ConnectionInterface $connection): string
    {
        try {
            $secrets = $this->credentials->all();
        } catch (\Throwable) {
            return '';
        }
        if ($connection !== null) {
            $secrets[] = $connection->getCredential();
        }

        return $this->redactor->redact($exception->getMessage(), $secrets);
    }
}
