<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ProviderPresentationsInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Connection\ListingPool;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;

/**
 * The providers the setup wizard offers — every provider that writes itself — as the wizard's browser code shows
 * them: how each is presented, what it needs, and where its stored settings stand.
 *
 * A decision-only provider is not offered: the wizard sets up the writing connection, and the configuration page
 * keeps choosing a decision-only provider. What a provider's stored settings say is limited to facts: whether a key
 * is set (never a character of it), whether its key or endpoint is fixed by the deployment, whether a call can be
 * built and why not, and the endpoint setting, which is no secret.
 *
 * @phpstan-type Offer array{
 *     code: string,
 *     label: string,
 *     description: string,
 *     icon: string,
 *     keyHint: string,
 *     consoleHint: string,
 *     requiresEndpoint: bool,
 *     requiresCredential: bool,
 *     defaultEndpoint: string,
 *     lists: bool,
 *     stored: array{
 *         endpoint: string,
 *         credentialSet: bool,
 *         credentialLocked: bool,
 *         endpointLocked: bool,
 *         usable: bool,
 *         refusal: string|null
 *     }
 * }
 */
class ProviderOffers
{
    /**
     * @param ProviderRegistryInterface $providers
     * @param ProviderPresentationsInterface $presentations
     * @param ProviderStatusInterface $statuses
     * @param ProviderSettingsInterface $settings
     * @param ListingPool $listings
     * @param ConnectionLocks $locks
     * @param ProviderPaths $paths
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderPresentationsInterface $presentations,
        private readonly ProviderStatusInterface $statuses,
        private readonly ProviderSettingsInterface $settings,
        private readonly ListingPool $listings,
        private readonly ConnectionLocks $locks,
        private readonly ProviderPaths $paths
    ) {
    }

    /**
     * The writing providers, by their declared sort order, then by their name in the reader's language
     *
     * @return list<Offer>
     * @throws InvalidDeclarationException When a provider's presentation is declared wrong
     */
    public function all(): array
    {
        $writers = $this->providers->forAbility(Ability::Writing);
        $fixed = $this->fixedPaths(array_keys($writers));
        $ranked = [];
        foreach ($writers as $code => $provider) {
            $ranked[] = [
                'order' => $this->presentations->of($code)->getSortOrder(),
                'offer' => $this->offer($provider, $fixed),
            ];
        }
        usort(
            $ranked,
            static fn (array $one, array $other): int => $one['order'] <=> $other['order']
                ?: strnatcasecmp($one['offer']['label'], $other['offer']['label'])
        );

        return array_map(static fn (array $entry): array => $entry['offer'], $ranked);
    }

    /**
     * One provider as the wizard shows it
     *
     * @param ProviderInterface $provider
     * @param list<string> $fixed The provider paths the deployment fixes
     * @return Offer
     * @throws InvalidDeclarationException
     */
    private function offer(ProviderInterface $provider, array $fixed): array
    {
        $code = $provider->getCode();
        $presentation = $this->presentations->of($code);
        $status = $this->statuses->of($code);

        return [
            'code' => $code,
            'label' => $this->translated($provider->getLabel()),
            'description' => $this->translated($presentation->getDescription()),
            'icon' => $presentation->getIcon(),
            'keyHint' => $presentation->getKeyHint(),
            'consoleHint' => $this->translated($presentation->getConsoleHint()),
            'requiresEndpoint' => $provider->requiresEndpoint(),
            'requiresCredential' => $provider->requiresCredential(),
            'defaultEndpoint' => $provider->getDefaultEndpoint(),
            'lists' => $this->listings->get($provider->getProtocol()) !== null,
            'stored' => [
                'endpoint' => $this->settings->endpoint($code),
                'credentialSet' => $status->isCredentialSet(),
                'credentialLocked' => in_array(
                    $this->paths->path($code, ProviderPaths::CREDENTIAL),
                    $fixed,
                    true
                ),
                'endpointLocked' => in_array($this->paths->path($code, ProviderPaths::ENDPOINT), $fixed, true),
                'usable' => $status->isUsable(),
                'refusal' => $status->getRefusal()?->value,
            ],
        ];
    }

    /**
     * The credential and endpoint paths of the providers that cannot be changed
     *
     * @param list<string> $codes
     * @return list<string>
     */
    private function fixedPaths(array $codes): array
    {
        $paths = [];
        foreach ($codes as $code) {
            $paths[] = $this->paths->path($code, ProviderPaths::CREDENTIAL);
            $paths[] = $this->paths->path($code, ProviderPaths::ENDPOINT);
        }

        return $this->locks->fixedAmong($paths);
    }

    /**
     * A declared source phrase in the reader's language; empty stays empty
     *
     * @param string $phrase
     * @return string
     */
    private function translated(string $phrase): string
    {
        return $phrase === '' ? '' : (string) __($phrase);
    }
}
