<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\ConfigGroupsBuilderInterface;
use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\AdminSetupWizard\Api\ScopeIdFactoryInterface;
use Hryvinskyi\AdminSetupWizard\Api\ScopeTreeInterface;
use Hryvinskyi\AdminSetupWizard\Api\SectionWriterInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Model\Price\ManualPriceRefusedException;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Settings\ConfigModuleSettings;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Checks a connection save whole, then writes it in one call of the section writer at the default scope.
 *
 * What is written: the module's switch on, the provider as the default writing and decision provider, and for the
 * provider each field that was sent — the endpoint, the key, the models, the manual prices. The stronger model, once
 * the request and the store are taken together, is never the default model. Manual prices are taken for the default
 * and the stronger model alone (as they stand once the request is applied), merged into the provider's stored rows
 * and checked by the rules of the price field before anything is written; the field's own save rule checks them
 * again in the write. A key always goes out beside an endpoint
 * when the provider needs one: the one sent, else the one stored (the deployment's, when it fixes it), so the key's
 * save rule binds it to the address it is meant for. A key with no endpoint to bind to is refused rather than stored
 * unbound.
 *
 * A field the deployment fixes is never sent: a key, an endpoint or a model sent anyway is refused, and so is a save
 * that needs the switch or a default provider to differ from what the deployment fixes. When any field refuses its
 * value, the section writer writes none of them.
 *
 * @phpstan-import-type SaveRequest from ConnectionRequestReader
 * @phpstan-import-type Field from ConfigGroupsBuilderInterface
 * @phpstan-import-type PriceText from ManualPriceMerge
 */
class ConnectionSaver implements ConnectionSaverInterface
{
    /**
     * The path of an ability's default provider, by the ability's value
     */
    private const DEFAULT_PROVIDER_PATH = ProviderPaths::SECTION . '/%s/provider';

    /**
     * The model fields of a provider, by the name a request gives each
     */
    private const MODEL_FIELDS = ['model' => ProviderPaths::MODEL, 'strongModel' => ProviderPaths::STRONG_MODEL];

    /**
     * @param ProviderRegistryInterface $providers
     * @param ProviderSettingsInterface $providerSettings
     * @param EndpointRules $endpointRules
     * @param ConnectionLocks $locks
     * @param ProviderPaths $paths
     * @param ConfigGroupsBuilderInterface $groupsBuilder
     * @param SectionWriterInterface $sectionWriter
     * @param ScopeIdFactoryInterface $scopeIds
     * @param ManualPriceMerge $priceMerge
     * @param ManualPriceRules $priceRules
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderSettingsInterface $providerSettings,
        private readonly EndpointRules $endpointRules,
        private readonly ConnectionLocks $locks,
        private readonly ProviderPaths $paths,
        private readonly ConfigGroupsBuilderInterface $groupsBuilder,
        private readonly SectionWriterInterface $sectionWriter,
        private readonly ScopeIdFactoryInterface $scopeIds,
        private readonly ManualPriceMerge $priceMerge,
        private readonly ManualPriceRules $priceRules
    ) {
    }

    /**
     * @inheritDoc
     */
    public function save(#[\SensitiveParameter] array $request): void
    {
        $provider = $this->writingProvider($request['provider']);
        $code = $provider->getCode();
        $credential = $this->credential($request);
        $endpoint = $this->endpoint($provider, $request['endpoint'] ?? null);
        $models = $this->models($request, $credential);
        $this->refuseSameModels($code, $models);
        $prices = $this->prices($code, $request['prices'] ?? null, $models);
        $this->refuseFixedFields(
            $code,
            $credential !== null,
            $endpoint !== null,
            array_keys($models),
            $prices !== null
        );
        $this->refuseFixedModuleSettings($code);
        if ($credential !== null && $endpoint === null && $provider->requiresEndpoint()) {
            $endpoint = $this->storedEndpoint($code);
        }

        $fields = [
            $this->field(ConfigModuleSettings::PATH_ENABLED, '1'),
            $this->field(sprintf(self::DEFAULT_PROVIDER_PATH, Ability::Decision->value), $code),
            $this->field(sprintf(self::DEFAULT_PROVIDER_PATH, Ability::Writing->value), $code),
        ];
        if ($endpoint !== null) {
            $fields[] = $this->field($this->paths->path($code, ProviderPaths::ENDPOINT), $endpoint);
        }
        if ($credential !== null) {
            $fields[] = $this->field($this->paths->path($code, ProviderPaths::CREDENTIAL), $credential);
        }
        foreach ($models as $field => $model) {
            $fields[] = $this->field($this->paths->path($code, $field), $model);
        }
        if ($prices !== null) {
            $fields[] = [
                'path' => $this->paths->path($code, ProviderPaths::MANUAL_PRICES),
                'field' => ['value' => $prices],
            ];
        }
        $this->write($fields);
    }

    /**
     * The provider the request names, when it writes
     *
     * @param string $code
     * @return ProviderInterface
     * @throws InvalidWizardRequestException
     */
    private function writingProvider(string $code): ProviderInterface
    {
        $provider = $this->providers->forAbility(Ability::Writing)[$code] ?? null;
        if ($provider === null) {
            throw new InvalidWizardRequestException(
                self::REASON_NOT_WRITING,
                sprintf('No provider that writes is declared under "%s".', $code)
            );
        }

        return $provider;
    }

    /**
     * The key typed, when one was sent
     *
     * @param SaveRequest $request
     * @return string|null
     * @throws InvalidWizardRequestException When an empty key was sent
     */
    private function credential(#[\SensitiveParameter] array $request): ?string
    {
        $credential = $request['credential'] ?? null;
        if ($credential !== null && trim($credential) === '') {
            throw new InvalidWizardRequestException(self::REASON_CREDENTIAL, 'The key sent is empty.');
        }

        return $credential;
    }

    /**
     * The endpoint sent, normalized as its save rule stores it; null when none was sent
     *
     * @param ProviderInterface $provider
     * @param string|null $endpoint
     * @return string|null
     * @throws InvalidWizardRequestException
     */
    private function endpoint(ProviderInterface $provider, ?string $endpoint): ?string
    {
        if ($endpoint === null) {
            return null;
        }
        if (!$provider->requiresEndpoint()) {
            throw new InvalidWizardRequestException(
                self::REASON_ENDPOINT_NOT_TAKEN,
                sprintf('The provider "%s" takes no endpoint from the merchant.', $provider->getCode())
            );
        }
        try {
            return $this->endpointRules->normalize(trim($endpoint));
        } catch (InvalidRequestException $invalid) {
            throw new InvalidWizardRequestException(
                self::REASON_ENDPOINT,
                'The endpoint is not an endpoint.',
                $invalid
            );
        }
    }

    /**
     * The models sent, keyed by the provider's field; an empty one asks for the provider's default
     *
     * @param SaveRequest $request
     * @param string|null $credential
     * @return array<string, string>
     * @throws InvalidWizardRequestException
     */
    private function models(#[\SensitiveParameter] array $request, #[\SensitiveParameter] ?string $credential): array
    {
        $models = [];
        foreach (self::MODEL_FIELDS as $name => $field) {
            $model = $request[$name] ?? null;
            if ($model === null) {
                continue;
            }
            $model = trim($model);
            if ($model !== ''
                && (preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1 || $model === $credential)
            ) {
                throw new InvalidWizardRequestException(self::REASON_MODEL, 'A model is not a model name.');
            }
            $models[$field] = $model;
        }

        return $models;
    }

    /**
     * Refuse a stronger model that is the default model, once the request is applied over the store
     *
     * @param string $code
     * @param array<string,string> $models the models sent, by field
     * @return void
     * @throws InvalidWizardRequestException
     */
    private function refuseSameModels(string $code, array $models): void
    {
        $chosen = $this->chosenModels($code, $models);
        if ($chosen['strong'] !== '' && $chosen['strong'] === $chosen['default']) {
            throw new InvalidWizardRequestException(
                self::REASON_SAME_MODELS,
                'The stronger model is the default model.'
            );
        }
    }

    /**
     * The default and the stronger model once the request is applied: each one sent, else the one stored
     *
     * @param string $code
     * @param array<string,string> $models the models sent, by field
     * @return array{default: string, strong: string}
     */
    private function chosenModels(string $code, array $models): array
    {
        return [
            'default' => $models[ProviderPaths::MODEL] ?? $this->providerSettings->model($code),
            'strong' => $models[ProviderPaths::STRONG_MODEL]
                ?? $this->providerSettings->tierModel($code, ModelTier::Stronger),
        ];
    }

    /**
     * The provider's manual price rows with the prices sent merged in and checked; null when none were sent
     *
     * @param string $code
     * @param array<string,PriceText>|null $prices
     * @param array<string,string> $models the models sent, by field
     * @return array<string, array{model: string, price_in: string, price_out: string}>|null
     * @throws InvalidWizardRequestException
     */
    private function prices(string $code, ?array $prices, array $models): ?array
    {
        if ($prices === null) {
            return null;
        }
        $chosen = array_filter($this->chosenModels($code, $models), static fn (string $model): bool => $model !== '');
        foreach (array_keys($prices) as $model) {
            if (!in_array($model, $chosen, true)) {
                throw new InvalidWizardRequestException(
                    self::REASON_PRICES,
                    'A manual price is sent for a model that is neither the default nor the stronger one.'
                );
            }
        }
        $merged = $this->priceMerge->merged($this->providerSettings->manualPriceRows($code) ?? [], $prices);
        try {
            return $this->priceRules->checked($code, $merged);
        } catch (ManualPriceRefusedException $refused) {
            throw new InvalidWizardRequestException(
                self::REASON_PRICES,
                sprintf('The manual prices are refused: %s', $refused->getReason()->value),
                $refused
            );
        } catch (InvalidDeclarationException $wrong) {
            throw new InvalidWizardRequestException(
                self::REASON_REFUSED,
                'The provider\'s price list is declared wrong, so its manual prices cannot be checked.',
                $wrong
            );
        }
    }

    /**
     * Refuse a provider field sent though the deployment fixes it
     *
     * @param string $code
     * @param bool $credential Whether a key is sent
     * @param bool $endpoint Whether an endpoint is sent
     * @param list<string> $models The model fields sent
     * @param bool $prices Whether manual prices are sent
     * @return void
     * @throws InvalidWizardRequestException
     */
    private function refuseFixedFields(
        string $code,
        bool $credential,
        bool $endpoint,
        array $models,
        bool $prices
    ): void {
        $sent = [];
        if ($prices) {
            $sent[$this->paths->path($code, ProviderPaths::MANUAL_PRICES)] = self::REASON_PRICES_LOCKED;
        }
        if ($credential) {
            $sent[$this->paths->path($code, ProviderPaths::CREDENTIAL)] = self::REASON_CREDENTIAL_LOCKED;
        }
        if ($endpoint) {
            $sent[$this->paths->path($code, ProviderPaths::ENDPOINT)] = self::REASON_ENDPOINT_LOCKED;
        }
        foreach ($models as $field) {
            $sent[$this->paths->path($code, $field)] = self::REASON_MODEL_LOCKED;
        }
        $fixed = $this->locks->fixedAmong(array_keys($sent))[0] ?? null;
        if ($fixed !== null) {
            throw new InvalidWizardRequestException(
                $sent[$fixed],
                sprintf('The deployment configuration fixes %s.', $fixed)
            );
        }
    }

    /**
     * Refuse a save that needs the switch or a default provider to differ from the value the deployment fixes
     *
     * @param string $code
     * @return void
     * @throws InvalidWizardRequestException
     */
    private function refuseFixedModuleSettings(string $code): void
    {
        $wanted = [
            ConfigModuleSettings::PATH_ENABLED => '1',
            sprintf(self::DEFAULT_PROVIDER_PATH, Ability::Decision->value) => $code,
            sprintf(self::DEFAULT_PROVIDER_PATH, Ability::Writing->value) => $code,
        ];
        foreach ($this->locks->valuesOf(array_keys($wanted)) as $path => $value) {
            if ($value !== $wanted[$path]) {
                throw new InvalidWizardRequestException(
                    self::REASON_SETTING_LOCKED,
                    sprintf('The deployment configuration fixes %s to another value.', $path)
                );
            }
        }
    }

    /**
     * The endpoint a key is bound to when none was sent: the provider's endpoint setting as the store reads it
     *
     * @param string $code
     * @return string
     * @throws InvalidWizardRequestException When there is none
     */
    private function storedEndpoint(string $code): string
    {
        $endpoint = $this->providerSettings->endpoint($code);
        if ($endpoint === '') {
            throw new InvalidWizardRequestException(
                self::REASON_ENDPOINT_REQUIRED,
                sprintf('The provider "%s" has no endpoint to bind the key to.', $code)
            );
        }

        return $endpoint;
    }

    /**
     * One field as the configuration page posts it
     *
     * @param string $path
     * @param string $value
     * @return Field
     */
    private function field(string $path, #[\SensitiveParameter] string $value): array
    {
        return ['path' => $path, 'field' => ['value' => $value]];
    }

    /**
     * Write the fields at the default scope in one call
     *
     * @param list<Field> $fields
     * @return void
     * @throws InvalidWizardRequestException When a field's save rule refuses its value
     * @throws \Exception When the write fails for another reason
     */
    private function write(#[\SensitiveParameter] array $fields): void
    {
        $groups = $this->groupsBuilder->build($fields)[ProviderPaths::SECTION] ?? [];
        try {
            $this->sectionWriter->write(
                $this->scopeIds->create(ScopeTreeInterface::DEFAULT_SCOPE),
                ProviderPaths::SECTION,
                $groups
            );
        } catch (LocalizedException $refused) {
            throw new InvalidWizardRequestException(
                self::REASON_REFUSED,
                'A setting of the connection refused its value; nothing was written.',
                $refused
            );
        }
    }
}
