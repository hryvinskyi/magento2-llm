<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;

/**
 * The origin a credential is bound to when it is entered.
 *
 * A credential goes only to the endpoint it was saved for. When the endpoint field is saved together with the
 * key, the key is bound to that endpoint's origin, or to the provider's declared default when the field is empty.
 * When no endpoint field comes with the key (a console command, a programmatic save of the one path), the key is
 * bound to the declared default's origin — never to an endpoint a setting already holds, which whoever saves the
 * key may not have chosen.
 */
class CredentialBinding
{
    /**
     * @param EndpointRules $endpointRules
     */
    public function __construct(
        private readonly EndpointRules $endpointRules
    ) {
    }

    /**
     * The origin a key entered now is bound to; null when there is no endpoint to bind it to
     *
     * @param ProviderInterface $provider
     * @param string|null $submittedEndpoint the endpoint saved with the key, empty for the default; null when no
     *     endpoint field came with the key
     * @return string|null
     * @throws InvalidRequestException when the submitted endpoint is not an endpoint
     */
    public function originFor(ProviderInterface $provider, ?string $submittedEndpoint): ?string
    {
        $endpoint = trim((string) $submittedEndpoint);
        if ($endpoint === '') {
            $endpoint = $provider->getDefaultEndpoint();
        }

        return $endpoint === '' ? null : $this->endpointRules->originOf($endpoint);
    }
}
