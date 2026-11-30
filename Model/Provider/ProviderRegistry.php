<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\UnknownProviderException;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;

/**
 * The providers other modules add to the `providers` argument in their global `etc/di.xml`, as pure data.
 *
 * Item name: the provider code. Item: an array with `label` and `protocol` (strings, required), `abilities` (an
 * array of ability values, `decision` and/or `writing`), `default_endpoint` and `default_model` (strings, empty
 * by default), `requires_credential` (boolean, true by default) and `requires_endpoint` (boolean, false by
 * default). Every declaration is checked when the registry is built; a bad one fails with an
 * InvalidDeclarationException naming the provider, and so does a key the definition does not know.
 *
 * Three more keys are admitted and kept as declared for the readers that own them: `presentation` (read by
 * ProviderPresentations), `models` and `prices_as_of` (read by ModelCatalogue). Each reader checks its part when
 * it is built.
 */
class ProviderRegistry implements ProviderRegistryInterface, DeclaredProviderDataInterface
{
    private const KNOWN_KEYS = [
        'label',
        'protocol',
        'abilities',
        'default_endpoint',
        'default_model',
        'requires_credential',
        'requires_endpoint',
        ...self::KEPT_KEYS,
    ];

    /**
     * The keys kept as declared for the readers that own them
     */
    private const KEPT_KEYS = ['presentation', 'models', 'prices_as_of'];

    /**
     * @var array<string, ProviderInterface>
     */
    private readonly array $providers;

    /**
     * @var array<string, array<string, mixed>>
     */
    private readonly array $kept;

    /**
     * @param ProviderFactoryInterface $providerFactory
     * @param array<mixed> $providers provider code => definition
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly ProviderFactoryInterface $providerFactory,
        array $providers = []
    ) {
        $declared = [];
        $kept = [];
        foreach ($providers as $code => $definition) {
            $code = (string) $code;
            $declared[$code] = $this->provider($code, $definition);
            $kept[$code] = is_array($definition)
                ? array_intersect_key($definition, array_flip(self::KEPT_KEYS))
                : [];
        }
        $this->providers = $declared;
        $this->kept = $kept;
    }

    /**
     * @inheritDoc
     */
    public function providerCodes(): array
    {
        return array_map('strval', array_keys($this->providers));
    }

    /**
     * @inheritDoc
     */
    public function declaredValue(string $providerCode, string $key): mixed
    {
        return $this->kept[$providerCode][$key] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function get(string $code): ProviderInterface
    {
        return $this->providers[$code] ?? throw new UnknownProviderException($code);
    }

    /**
     * @inheritDoc
     */
    public function has(string $code): bool
    {
        return isset($this->providers[$code]);
    }

    /**
     * @inheritDoc
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @inheritDoc
     */
    public function forAbility(Ability $ability): array
    {
        return array_filter(
            $this->providers,
            static fn (ProviderInterface $provider): bool => in_array($ability, $provider->getAbilities(), true)
        );
    }

    /**
     * @inheritDoc
     */
    public function forDecisionByEstimate(): array
    {
        return array_filter(
            $this->providers,
            static fn (ProviderInterface $provider): bool =>
                in_array(Ability::Writing, $provider->getAbilities(), true)
                && !in_array(Ability::Decision, $provider->getAbilities(), true)
        );
    }

    /**
     * Build one provider from its declaration
     *
     * @param string $code
     * @param mixed $definition
     * @return ProviderInterface
     * @throws InvalidDeclarationException
     */
    private function provider(string $code, mixed $definition): ProviderInterface
    {
        if (!is_array($definition)) {
            $this->refuse($code, 'is declared as something other than an array of settings');
        }
        $unknown = array_diff(array_map('strval', array_keys($definition)), self::KNOWN_KEYS);
        if ($unknown !== []) {
            $this->refuse($code, sprintf('declares unknown settings: %s', implode(', ', $unknown)));
        }

        return $this->providerFactory->create(
            $code,
            $this->string($code, $definition, 'label', null),
            $this->string($code, $definition, 'protocol', null),
            $this->abilities($code, $definition['abilities'] ?? null),
            $this->string($code, $definition, 'default_endpoint', ''),
            $this->string($code, $definition, 'default_model', ''),
            $this->boolean($code, $definition, 'requires_credential', true),
            $this->boolean($code, $definition, 'requires_endpoint', false)
        );
    }

    /**
     * A string setting; required when it has no default
     *
     * @param string $code
     * @param array<mixed> $definition
     * @param string $key
     * @param string|null $default
     * @return string
     * @throws InvalidDeclarationException
     */
    private function string(string $code, array $definition, string $key, ?string $default): string
    {
        $value = $definition[$key] ?? $default;
        if (!is_string($value)) {
            $this->refuse($code, sprintf('needs "%s" as a string', $key));
        }

        return $value;
    }

    /**
     * A boolean setting
     *
     * @param string $code
     * @param array<mixed> $definition
     * @param string $key
     * @param bool $default
     * @return bool
     * @throws InvalidDeclarationException
     */
    private function boolean(string $code, array $definition, string $key, bool $default): bool
    {
        $value = $definition[$key] ?? $default;
        if (!is_bool($value)) {
            $this->refuse($code, sprintf('needs "%s" as a boolean', $key));
        }

        return $value;
    }

    /**
     * The abilities: an array of known ability values, whatever its item names
     *
     * @param string $code
     * @param mixed $abilities
     * @return list<Ability>
     * @throws InvalidDeclarationException
     */
    private function abilities(string $code, mixed $abilities): array
    {
        if (!is_array($abilities) || $abilities === []) {
            $this->refuse($code, 'needs "abilities" as a non-empty array of ability values');
        }
        $known = [];
        foreach ($abilities as $value) {
            $ability = is_string($value) ? Ability::tryFrom($value) : null;
            if ($ability === null) {
                $shown = is_string($value) ? $value : get_debug_type($value);
                $this->refuse($code, sprintf('declares an unknown ability "%s"', $shown));
            }
            $known[] = $ability;
        }

        return $known;
    }

    /**
     * Refuse a declaration that cannot be read
     *
     * @param string $code
     * @param string $problem
     * @return never
     * @throws InvalidDeclarationException
     */
    private function refuse(string $code, string $problem): never
    {
        throw new InvalidDeclarationException(
            InvalidDeclarationException::REASON_DEFINITION,
            sprintf('Provider "%s" %s.', $code, $problem)
        );
    }
}
