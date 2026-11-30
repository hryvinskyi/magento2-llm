<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\ProviderStatusFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderStatusInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Health\ProviderHealthInterface;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The one rule that decides whether a provider is called, where, with which model and with which credential.
 *
 * A connection is built only when every check below passes, in this order; the first that fails is the refusal:
 * 1. a provider is declared under the code (`unknown_provider`);
 * 2. the endpoint setting, when set, is an endpoint (`invalid_endpoint`);
 * 3. there is an endpoint: the setting when set, else the declared default (`no_endpoint`);
 * 4. there is a model: the override passed in, else the model setting, else the declared default (`no_model`),
 *    and it is a model name (`invalid_model`);
 * 4a. the model does not contain the credential the call would carry, when that credential is not empty
 *    (`model_holds_credential`): a key pasted into the model field must never be sent, shown or written as a
 *    model name;
 * 5. for a provider that requires a credential: one is stored (`no_credential`); when it is bound to an origin,
 *    that is the endpoint's origin (`origin_mismatch`); when it is not bound, the endpoint is on the origin of
 *    the provider's declared default (`unbound_credential`);
 * 6. on the stored settings only, after every other check: the provider has not refused its stored credential on a
 *    call (`credential_refused`, ProviderHealthInterface). The pause ends when a credential is saved for the
 *    provider, a connection test with the stored credential passes, or a call to it is answered.
 * A provider that requires no credential gets an empty one, and the origin rules do not apply to it.
 *
 * The status is the same answer without the connection. The credential is read to build a connection and to
 * compare it with the model, and is handed to nothing but the connection factory: it is in no status, no refusal
 * and no exception message.
 * Nothing is cached: a connection is built for one call. It carries the store's timeout setting, read when it is
 * built, which bounds every request over it; a timeout the protocol names may only shorten it.
 *
 * A connection test asks the same rule about a candidate, without step 6, so a refused provider can always be
 * tested again. An endpoint typed and not saved takes the place of the endpoint setting, so the stored credential
 * goes to it only when the origin rule of step 5 allows it there. A credential typed with the test replaces the
 * stored one and step 5 does not apply to it: it goes wherever it was typed for. A test that sends no model (a
 * protocol's model listing) asks without step 4: the connection then carries no model; step 4a still refuses a
 * stored model that is not empty and holds the credential, and every other step keeps its place, the origin rule
 * of step 5 included.
 */
class ConnectionResolver
{
    /**
     * @param ProviderRegistryInterface $providers
     * @param ProviderSettingsInterface $settings
     * @param EndpointRules $endpointRules
     * @param ConnectionFactoryInterface $connectionFactory
     * @param ProviderStatusFactoryInterface $statusFactory
     * @param CallLimitsInterface $callLimits
     * @param ProviderHealthInterface $health
     * @param EffectiveModelInterface $models
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderSettingsInterface $settings,
        private readonly EndpointRules $endpointRules,
        private readonly ConnectionFactoryInterface $connectionFactory,
        private readonly ProviderStatusFactoryInterface $statusFactory,
        private readonly CallLimitsInterface $callLimits,
        private readonly ProviderHealthInterface $health,
        private readonly EffectiveModelInterface $models
    ) {
    }

    /**
     * Whether a connection to the provider would be built now, and why not
     *
     * @param string $providerCode
     * @param string|null $modelOverride the model a feature asks for; null or empty for the provider's
     * @return ProviderStatusInterface
     * @throws LocalizedException when the providers' health cannot be read
     */
    public function status(string $providerCode, ?string $modelOverride = null): ProviderStatusInterface
    {
        return $this->stored($providerCode, $this->settings->endpoint($providerCode), $modelOverride);
    }

    /**
     * A connection to the provider for one call; null when the status refuses one
     *
     * @param string $providerCode
     * @param string|null $modelOverride the model a feature asks for; null or empty for the provider's
     * @return ConnectionInterface|null
     * @throws LocalizedException when the providers' health cannot be read
     */
    public function connection(string $providerCode, ?string $modelOverride = null): ?ConnectionInterface
    {
        $endpointSetting = $this->settings->endpoint($providerCode);
        if (!$this->stored($providerCode, $endpointSetting, $modelOverride)->isUsable()) {
            return null;
        }
        $provider = $this->providers->get($providerCode);

        return $this->build($provider, $endpointSetting, $modelOverride, $this->credentialFor($provider, null));
    }

    /**
     * Whether a test connection would be built
     *
     * A candidate endpoint takes the place of the endpoint setting, and either the stored credential goes under
     * the origin rule or a credential typed with the test replaces it.
     *
     * @param string $providerCode
     * @param string $candidateEndpoint an endpoint typed and not saved; empty for the endpoint setting
     * @param string $typedCredential a credential typed with the test; empty for the stored one
     * @param bool $modelRequired false for a test that sends no model: the model checks of step 4 do not apply
     * @return ProviderStatusInterface
     */
    public function candidateStatus(
        string $providerCode,
        string $candidateEndpoint,
        #[\SensitiveParameter] string $typedCredential = '',
        bool $modelRequired = true
    ): ProviderStatusInterface {
        return $this->evaluate(
            $providerCode,
            $this->candidateSetting($providerCode, $candidateEndpoint),
            null,
            $this->typedOrNull($typedCredential),
            $modelRequired
        );
    }

    /**
     * A test connection, built the way candidateStatus() decides; null when it refuses one
     *
     * @param string $providerCode
     * @param string $candidateEndpoint an endpoint typed and not saved; empty for the endpoint setting
     * @param string $typedCredential a credential typed with the test; empty for the stored one
     * @param bool $modelRequired false for a test that sends no model: the connection then carries no model
     * @return ConnectionInterface|null
     */
    public function candidateConnection(
        string $providerCode,
        string $candidateEndpoint,
        #[\SensitiveParameter] string $typedCredential = '',
        bool $modelRequired = true
    ): ?ConnectionInterface {
        $endpointSetting = $this->candidateSetting($providerCode, $candidateEndpoint);
        $typed = $this->typedOrNull($typedCredential);
        if (!$this->evaluate($providerCode, $endpointSetting, null, $typed, $modelRequired)->isUsable()) {
            return null;
        }
        $provider = $this->providers->get($providerCode);

        return $this->build(
            $provider,
            $endpointSetting,
            null,
            $this->credentialFor($provider, $typed),
            $modelRequired
        );
    }

    /**
     * The rule on the stored settings: every check, then the provider's health
     *
     * The health is read only once every other check passed, so a provider refused for another reason costs no
     * read of it.
     *
     * @param string $providerCode
     * @param string $endpointSetting
     * @param string|null $modelOverride
     * @return ProviderStatusInterface
     * @throws LocalizedException when the providers' health cannot be read
     */
    private function stored(
        string $providerCode,
        string $endpointSetting,
        ?string $modelOverride
    ): ProviderStatusInterface {
        $status = $this->evaluate($providerCode, $endpointSetting, $modelOverride, null);
        if (!$status->isUsable() || $this->health->refusedSince($providerCode) === null) {
            return $status;
        }

        return $this->statusOf(
            $status->isCredentialSet(),
            $status->getBoundOrigin(),
            $status->getEndpointOrigin(),
            ConnectionRefusal::CredentialRefused
        );
    }

    /**
     * The rule, with an endpoint setting given: the stored one or a candidate
     *
     * @param string $providerCode
     * @param string $endpointSetting
     * @param string|null $modelOverride
     * @param string|null $typedCredential a credential that replaces the stored one; null for the stored one
     * @param bool $modelRequired false when no model is sent: step 4 does not apply
     * @return ProviderStatusInterface
     */
    private function evaluate(
        string $providerCode,
        string $endpointSetting,
        ?string $modelOverride,
        #[\SensitiveParameter] ?string $typedCredential,
        bool $modelRequired = true
    ): ProviderStatusInterface {
        $credentialSet = $this->settings->hasCredential($providerCode);
        $boundOrigin = $this->boundOrigin($providerCode);
        $settingIsValid = $endpointSetting !== '' && $this->endpointRules->isValid($endpointSetting);
        $settingOrigin = $settingIsValid ? $this->endpointRules->originOf($endpointSetting) : '';

        if (!$this->providers->has($providerCode)) {
            return $this->statusOf($credentialSet, $boundOrigin, $settingOrigin, ConnectionRefusal::UnknownProvider);
        }
        $provider = $this->providers->get($providerCode);
        if ($endpointSetting !== '' && !$settingIsValid) {
            return $this->statusOf($credentialSet, $boundOrigin, '', ConnectionRefusal::InvalidEndpoint);
        }
        $endpoint = $this->effectiveEndpoint($provider, $endpointSetting);
        if ($endpoint === '') {
            return $this->statusOf($credentialSet, $boundOrigin, '', ConnectionRefusal::NoEndpoint);
        }
        $endpointOrigin = $this->endpointRules->originOf($endpoint);
        $model = $this->models->of($provider, $modelOverride);
        if ($modelRequired && $model === '') {
            return $this->statusOf($credentialSet, $boundOrigin, $endpointOrigin, ConnectionRefusal::NoModel);
        }
        if ($modelRequired && preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
            return $this->statusOf($credentialSet, $boundOrigin, $endpointOrigin, ConnectionRefusal::InvalidModel);
        }
        $credential = $this->credentialFor($provider, $typedCredential);
        if ($credential !== '' && str_contains($model, $credential)) {
            return $this->statusOf(
                $credentialSet,
                $boundOrigin,
                $endpointOrigin,
                ConnectionRefusal::ModelHoldsCredential
            );
        }
        $refusal = $provider->requiresCredential() && $typedCredential === null
            ? $this->credentialRefusal($provider, $credentialSet, $boundOrigin, $endpointOrigin)
            : null;

        return $this->statusOf($credentialSet, $boundOrigin, $endpointOrigin, $refusal);
    }

    /**
     * The connection, once the rule allows one
     *
     * @param ProviderInterface $provider
     * @param string $endpointSetting
     * @param string|null $modelOverride
     * @param string $credential
     * @param bool $modelRequired false when no model is sent: the connection carries none
     * @return ConnectionInterface
     */
    private function build(
        ProviderInterface $provider,
        string $endpointSetting,
        ?string $modelOverride,
        #[\SensitiveParameter] string $credential,
        bool $modelRequired = true
    ): ConnectionInterface {
        return $this->connectionFactory->create(
            $provider,
            $this->effectiveEndpoint($provider, $endpointSetting),
            $modelRequired ? $this->models->of($provider, $modelOverride) : '',
            $credential,
            $this->callLimits->timeoutSeconds()
        );
    }

    /**
     * The credential a call to the provider would carry
     *
     * The typed one when given, else the stored one; empty for a provider that requires none.
     *
     * @param ProviderInterface $provider
     * @param string|null $typedCredential
     * @return string
     */
    private function credentialFor(ProviderInterface $provider, #[\SensitiveParameter] ?string $typedCredential): string
    {
        if (!$provider->requiresCredential()) {
            return '';
        }

        return $typedCredential ?? $this->settings->credential($provider->getCode());
    }

    /**
     * A typed credential, or null when nothing but blanks was typed
     *
     * @param string $typedCredential
     * @return string|null
     */
    private function typedOrNull(#[\SensitiveParameter] string $typedCredential): ?string
    {
        return trim($typedCredential) !== '' ? $typedCredential : null;
    }

    /**
     * The endpoint setting a test is judged with: the candidate when one is typed, else the stored setting
     *
     * @param string $providerCode
     * @param string $candidateEndpoint
     * @return string
     */
    private function candidateSetting(string $providerCode, string $candidateEndpoint): string
    {
        $candidate = trim($candidateEndpoint);

        return $candidate !== '' ? $candidate : $this->settings->endpoint($providerCode);
    }

    /**
     * Why a stored credential may not go to the endpoint's origin; null when it may
     *
     * @param ProviderInterface $provider
     * @param bool $credentialSet
     * @param string $boundOrigin
     * @param string $endpointOrigin
     * @return ConnectionRefusal|null
     */
    private function credentialRefusal(
        ProviderInterface $provider,
        bool $credentialSet,
        string $boundOrigin,
        string $endpointOrigin
    ): ?ConnectionRefusal {
        if (!$credentialSet) {
            return ConnectionRefusal::NoCredential;
        }
        if ($boundOrigin !== '') {
            return $boundOrigin === $endpointOrigin ? null : ConnectionRefusal::OriginMismatch;
        }
        $default = $provider->getDefaultEndpoint();

        return $default !== '' && $this->endpointRules->originOf($default) === $endpointOrigin
            ? null
            : ConnectionRefusal::UnboundCredential;
    }

    /**
     * The endpoint a call goes to: the setting when set, else the declared default; empty when there is none
     *
     * Called only once the setting is known to be empty or an endpoint.
     *
     * @param ProviderInterface $provider
     * @param string $endpointSetting
     * @return string
     */
    private function effectiveEndpoint(ProviderInterface $provider, string $endpointSetting): string
    {
        return $endpointSetting !== ''
            ? $this->endpointRules->normalize($endpointSetting)
            : $provider->getDefaultEndpoint();
    }

    /**
     * The stored bound origin, written the way originOf() writes origins when it is an endpoint, else as stored
     *
     * A stored value that is not an endpoint can never equal an endpoint's origin, so a credential beside it is
     * refused with `origin_mismatch`.
     *
     * @param string $providerCode
     * @return string
     */
    private function boundOrigin(string $providerCode): string
    {
        $stored = $this->settings->boundOrigin($providerCode);

        return $stored !== '' && $this->endpointRules->isValid($stored)
            ? $this->endpointRules->originOf($stored)
            : $stored;
    }

    /**
     * A status, usable when there is no refusal
     *
     * @param bool $credentialSet
     * @param string $boundOrigin
     * @param string $endpointOrigin
     * @param ConnectionRefusal|null $refusal
     * @return ProviderStatusInterface
     */
    private function statusOf(
        bool $credentialSet,
        string $boundOrigin,
        string $endpointOrigin,
        ?ConnectionRefusal $refusal
    ): ProviderStatusInterface {
        return $this->statusFactory->create($credentialSet, $boundOrigin, $endpointOrigin, $refusal);
    }
}
