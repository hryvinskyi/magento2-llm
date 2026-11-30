<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface;

/**
 * A provider's status; built through ProviderStatusFactoryInterface.
 *
 * The refusal comes last and defaults to null, so the factory adapter leaves it out when there is none: the
 * compiled object manager reads a null it is handed for an enum-typed parameter as "not given".
 */
class ProviderStatus implements ProviderStatusInterface
{
    /**
     * @param bool $credentialSet
     * @param string $boundOrigin
     * @param string $endpointOrigin
     * @param ConnectionRefusal|null $refusal
     */
    public function __construct(
        private readonly bool $credentialSet,
        private readonly string $boundOrigin,
        private readonly string $endpointOrigin,
        private readonly ?ConnectionRefusal $refusal = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function isCredentialSet(): bool
    {
        return $this->credentialSet;
    }

    /**
     * @inheritDoc
     */
    public function getBoundOrigin(): string
    {
        return $this->boundOrigin;
    }

    /**
     * @inheritDoc
     */
    public function getEndpointOrigin(): string
    {
        return $this->endpointOrigin;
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
    public function isUsable(): bool
    {
        return $this->refusal === null;
    }
}
