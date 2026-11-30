<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;

/**
 * What came back from sending a request, valid by construction; built through HttpExchangeFactoryInterface.
 *
 * The failure comes last and defaults to null, so the factory adapter leaves it out for a delivered answer: the
 * compiled object manager reads a null it is handed for an enum-typed parameter as "not given".
 */
class HttpExchange implements HttpExchangeInterface
{
    private const MAX_ATTEMPTS = 2;

    /**
     * @var array<string, string>
     */
    private readonly array $headers;

    /**
     * @param int $status
     * @param string $body
     * @param array<mixed> $headers header name => value; only KEPT_HEADERS are kept
     * @param int $attempts
     * @param string $detail
     * @param TransportFailure|null $failure
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly int $status,
        private readonly string $body,
        array $headers,
        private readonly int $attempts,
        private readonly string $detail,
        private readonly ?TransportFailure $failure = null
    ) {
        if ($attempts < 0 || $attempts > self::MAX_ATTEMPTS) {
            $this->refuse(sprintf('An exchange has 0 to %d attempts.', self::MAX_ATTEMPTS));
        }
        $kept = $this->keptHeaders($headers);
        if ($failure === null) {
            $this->checkDelivered($status, $attempts);
        } else {
            $this->checkFailed($failure, $status, $body, $kept, $attempts);
        }
        $this->headers = $kept;
    }

    /**
     * @inheritDoc
     */
    public function isDelivered(): bool
    {
        return $this->failure === null;
    }

    /**
     * @inheritDoc
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * @inheritDoc
     */
    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @inheritDoc
     */
    public function getHeader(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function getFailure(): ?TransportFailure
    {
        return $this->failure;
    }

    /**
     * @inheritDoc
     */
    public function getAttempts(): int
    {
        return $this->attempts;
    }

    /**
     * @inheritDoc
     */
    public function getDetail(): string
    {
        return $this->detail;
    }

    /**
     * The headers a protocol may read, by lower-case name
     *
     * @param array<mixed> $headers
     * @return array<string, string>
     */
    private function keptHeaders(array $headers): array
    {
        $kept = [];
        foreach ($headers as $name => $value) {
            $name = strtolower((string) $name);
            if (in_array($name, self::KEPT_HEADERS, true) && is_string($value)) {
                $kept[$name] = $value;
            }
        }

        return $kept;
    }

    /**
     * A delivered answer has an HTTP status and was sent at least once
     *
     * @param int $status
     * @param int $attempts
     * @return void
     * @throws InvalidRequestException
     */
    private function checkDelivered(int $status, int $attempts): void
    {
        if ($status < 100 || $status > 599 || $attempts < 1) {
            $this->refuse('A delivered exchange has a status of 100 to 599 and at least one attempt.');
        }
    }

    /**
     * A failed exchange carries nothing of an answer; a refused address was never sent
     *
     * @param TransportFailure $failure
     * @param int $status
     * @param string $body
     * @param array<string,string> $headers
     * @param int $attempts
     * @return void
     * @throws InvalidRequestException
     */
    private function checkFailed(
        TransportFailure $failure,
        int $status,
        string $body,
        array $headers,
        int $attempts
    ): void {
        if ($status !== 0 || $body !== '' || $headers !== []) {
            $this->refuse('A failed exchange has status 0, no body and no header.');
        }
        if ($failure === TransportFailure::RefusedAddress && $attempts !== 0) {
            $this->refuse('A refused address is never sent.');
        }
    }

    /**
     * Refuse a value that breaks the rules
     *
     * @param string $message
     * @return never
     * @throws InvalidRequestException
     */
    private function refuse(string $message): never
    {
        throw new InvalidRequestException(InvalidRequestException::REASON_EXCHANGE, $message);
    }
}
