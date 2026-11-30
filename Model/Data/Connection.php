<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;

/**
 * A provider as this store configured it, for one call; built through ConnectionFactoryInterface.
 *
 * The credential never shows up where a connection can be printed or stored:
 * - the constructor marks it #[\SensitiveParameter], so a stack trace shows a placeholder for it;
 * - `var_dump()` and `print_r()` go through __debugInfo, which says only whether a credential is set;
 * - it is kept inside a closure rather than in a string property, so `var_export()` prints no trace of it;
 * - there is no string form and no JSON form (a JSON encoding holds no property at all);
 * - serializing a connection throws, and so does unserializing one.
 */
class Connection implements ConnectionInterface
{
    /**
     * @var \Closure(): string
     */
    private readonly \Closure $credential;

    /**
     * @param ProviderInterface $provider
     * @param string $endpoint
     * @param string $model
     * @param string $credential
     * @param int $timeoutSeconds the total timeout of a request that names none; 0 for the transport's default
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly string $endpoint,
        private readonly string $model,
        #[\SensitiveParameter] string $credential,
        private readonly int $timeoutSeconds = 0
    ) {
        if (trim($endpoint) === '') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_ENDPOINT,
                sprintf('A connection to provider "%s" needs an endpoint.', $provider->getCode())
            );
        }
        if ($model !== '' && preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MODEL,
                sprintf('A model name must be empty or match %s.', ProviderInterface::MODEL_PATTERN)
            );
        }
        if ($credential === '' && $provider->requiresCredential()) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CREDENTIAL,
                sprintf('Provider "%s" requires a credential.', $provider->getCode())
            );
        }
        if ($timeoutSeconds < 0 || $timeoutSeconds > HttpRequestInterface::MAX_TOTAL_SECONDS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_TIMEOUT,
                sprintf(
                    'A connection\'s timeout is 0 for the default or 1 to %d seconds.',
                    HttpRequestInterface::MAX_TOTAL_SECONDS
                )
            );
        }
        $this->credential = static fn (): string => $credential;
    }

    /**
     * @inheritDoc
     */
    public function getProvider(): ProviderInterface
    {
        return $this->provider;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    /**
     * @inheritDoc
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * @inheritDoc
     */
    public function getCredential(): string
    {
        return ($this->credential)();
    }

    /**
     * @inheritDoc
     */
    public function getTimeoutSeconds(): int
    {
        return $this->timeoutSeconds;
    }

    /**
     * What `var_dump()` and `print_r()` show: everything but the credential, and only whether one is set
     *
     * @return array<string, string|bool|int>
     */
    public function __debugInfo(): array
    {
        return [
            'provider' => $this->provider->getCode(),
            'endpoint' => $this->endpoint,
            'model' => $this->model,
            'credentialSet' => $this->getCredential() !== '',
            'timeoutSeconds' => $this->timeoutSeconds,
        ];
    }

    /**
     * A connection is built for one call and is never stored
     *
     * @return array<string, mixed>
     * @throws \LogicException always
     */
    public function __serialize(): array
    {
        throw new \LogicException('A connection is built for one call and cannot be serialized.');
    }

    /**
     * A connection is never restored from stored data
     *
     * @param array<string,mixed> $data
     * @return void
     * @throws \LogicException always
     */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('A connection cannot be unserialized.');
    }
}
