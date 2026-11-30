<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * A connection test's answer, valid by construction; built through ConnectionTestResultFactoryInterface.
 *
 * The refusal comes last and defaults to null, so the factory adapter leaves it out when there is none: the
 * compiled object manager reads a null it is handed for an enum-typed parameter as "not given".
 *
 * A list comes only with `ok`, and model ids only with a list: each a model name, none twice, at most
 * MAX_MODELS. The origin is empty or `scheme://host[:port]`, the form the endpoint rules write an origin in.
 */
class ConnectionTestResult implements ConnectionTestResultInterface
{
    /**
     * The reasons a refusal may come with
     */
    private const REFUSAL_REASONS = [
        ConnectionTestReason::NotConfigured->value => true,
        ConnectionTestReason::CredentialRequired->value => true,
    ];

    /**
     * Grammar of an origin: a scheme, a host or a bracketed address, and an optional port; nothing else
     */
    private const ORIGIN_PATTERN = '#^https?://(?:[A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(?::[0-9]{1,5})?$#D';

    /**
     * @var list<string>
     */
    private readonly array $models;

    /**
     * @param ConnectionTestReason $reason
     * @param array<mixed> $models
     * @param bool $listed
     * @param string $origin
     * @param ConnectionRefusal|null $refusal
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly ConnectionTestReason $reason,
        array $models = [],
        private readonly bool $listed = false,
        private readonly string $origin = '',
        private readonly ?ConnectionRefusal $refusal = null
    ) {
        if ($refusal !== null && !isset(self::REFUSAL_REASONS[$reason->value])) {
            $this->refuse(sprintf('A connection test answering "%s" carries no refusal.', $reason->value));
        }
        if ($listed && $reason !== ConnectionTestReason::Ok) {
            $this->refuse(sprintf('A connection test answering "%s" carries no model list.', $reason->value));
        }
        if ($origin !== '' && preg_match(self::ORIGIN_PATTERN, $origin) !== 1) {
            $this->refuse('The origin of a connection test is scheme://host[:port] or empty.');
        }
        $this->models = $this->validModels($models, $listed);
    }

    /**
     * @inheritDoc
     */
    public function isSuccessful(): bool
    {
        return $this->reason === ConnectionTestReason::Ok;
    }

    /**
     * @inheritDoc
     */
    public function getReason(): ConnectionTestReason
    {
        return $this->reason;
    }

    /**
     * @inheritDoc
     */
    public function getRefusal(): ?ConnectionRefusal
    {
        return $this->refusal;
    }

    /**
     * @inheritDoc
     */
    public function getModels(): array
    {
        return $this->models;
    }

    /**
     * @inheritDoc
     */
    public function isListed(): bool
    {
        return $this->listed;
    }

    /**
     * @inheritDoc
     */
    public function getOrigin(): string
    {
        return $this->origin;
    }

    /**
     * The model ids, each a model name, none twice, at most MAX_MODELS, and only with a list
     *
     * @param array<mixed> $models
     * @param bool $listed
     * @return list<string>
     * @throws InvalidRequestException
     */
    private function validModels(array $models, bool $listed): array
    {
        if ($models !== [] && !$listed) {
            $this->refuse('Model ids come only with a model list.');
        }
        if (count($models) > self::MAX_MODELS) {
            $this->refuse(sprintf('A connection test carries at most %d model ids.', self::MAX_MODELS));
        }
        $valid = [];
        foreach ($models as $model) {
            if (!is_string($model) || preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
                $this->refuse('Every model id a connection test carries is a model name.');
            }
            if (in_array($model, $valid, true)) {
                $this->refuse('A connection test carries each model id once.');
            }
            $valid[] = $model;
        }

        return $valid;
    }

    /**
     * Refuse a result that breaks a rule
     *
     * @param string $problem
     * @return never
     * @throws InvalidRequestException
     */
    private function refuse(string $problem): never
    {
        throw new InvalidRequestException(InvalidRequestException::REASON_OUTCOME, $problem);
    }
}
