<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;

/**
 * A provider definition, valid by construction; built through ProviderFactoryInterface by the provider registry.
 *
 * A declared default endpoint is checked against the endpoint grammar every other endpoint is checked against, and
 * kept without a trailing `/`.
 */
class Provider implements ProviderInterface
{
    /**
     * @var list<Ability>
     */
    private readonly array $abilities;

    /**
     * @var string
     */
    private readonly string $defaultEndpoint;

    /**
     * @param EndpointRules $endpointRules
     * @param string $code
     * @param string $label
     * @param string $protocol
     * @param array<mixed> $abilities
     * @param string $defaultEndpoint
     * @param string $defaultModel
     * @param bool $requiresCredential
     * @param bool $requiresEndpoint
     * @throws InvalidDeclarationException
     */
    public function __construct(
        EndpointRules $endpointRules,
        private readonly string $code,
        private readonly string $label,
        private readonly string $protocol,
        array $abilities,
        string $defaultEndpoint,
        private readonly string $defaultModel,
        private readonly bool $requiresCredential,
        private readonly bool $requiresEndpoint
    ) {
        if (preg_match(self::CODE_PATTERN, $code) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_PROVIDER_CODE,
                sprintf('Provider code "%s" must match %s.', $code, self::CODE_PATTERN)
            );
        }
        if (trim($label) === '') {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_LABEL,
                sprintf('Provider "%s" needs a label.', $code)
            );
        }
        if (preg_match(self::CODE_PATTERN, $protocol) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_PROTOCOL,
                sprintf('Provider "%s" needs a protocol code matching %s.', $code, self::CODE_PATTERN)
            );
        }
        $this->abilities = $this->validAbilities($abilities);
        if ($defaultEndpoint !== '' && !$endpointRules->isValid($defaultEndpoint)) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ENDPOINT,
                sprintf(
                    'The default endpoint of provider "%s" must be empty, or https://host[:port][/path] or an http://'
                    . ' address on this machine, without user information, query or fragment.',
                    $code
                )
            );
        }
        $this->defaultEndpoint = $defaultEndpoint === '' ? '' : $endpointRules->normalize($defaultEndpoint);
        if ($defaultEndpoint === '' && !$requiresEndpoint) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ENDPOINT,
                sprintf('Provider "%s" asks for no endpoint, so it declares a default one.', $code)
            );
        }
        if ($defaultModel !== '' && preg_match(self::MODEL_PATTERN, $defaultModel) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_MODEL,
                sprintf('The default model of provider "%s" must be empty or match %s.', $code, self::MODEL_PATTERN)
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getCode(): string
    {
        return $this->code;
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @inheritDoc
     */
    public function getProtocol(): string
    {
        return $this->protocol;
    }

    /**
     * @inheritDoc
     */
    public function getAbilities(): array
    {
        return $this->abilities;
    }

    /**
     * @inheritDoc
     */
    public function getDefaultEndpoint(): string
    {
        return $this->defaultEndpoint;
    }

    /**
     * @inheritDoc
     */
    public function getDefaultModel(): string
    {
        return $this->defaultModel;
    }

    /**
     * @inheritDoc
     */
    public function requiresCredential(): bool
    {
        return $this->requiresCredential;
    }

    /**
     * @inheritDoc
     */
    public function requiresEndpoint(): bool
    {
        return $this->requiresEndpoint;
    }

    /**
     * At least one ability, none twice
     *
     * @param array<mixed> $abilities
     * @return list<Ability>
     * @throws InvalidDeclarationException
     */
    private function validAbilities(array $abilities): array
    {
        $valid = [];
        foreach ($abilities as $ability) {
            if (!$ability instanceof Ability || in_array($ability, $valid, true)) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ABILITY,
                    sprintf('Provider "%s" lists its abilities once each.', $this->code)
                );
            }
            $valid[] = $ability;
        }
        if ($valid === []) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ABILITY,
                sprintf('Provider "%s" needs at least one ability.', $this->code)
            );
        }

        return $valid;
    }
}
