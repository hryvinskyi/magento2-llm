<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ProviderPresentationsInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Health\ProviderHealthView;
use Hryvinskyi\Llm\Model\Settings\ModuleSettingsInterface;
use Hryvinskyi\Llm\Model\Usage\ProviderActivityInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * The connection as the Usage page's top card shows it now: the selected provider's name and icon, whether the module
 * is switched on, whether a call to the provider could be built, since when the provider has refused its stored key,
 * and its newest request
 *
 * The card uses the writing default when set and otherwise uses the conversation default. It leaves out keys and
 * endpoints. When neither default is set, the card carries no provider.
 *
 * @phpstan-type Connection array{
 *     provider: array{code: string, label: string, icon: string}|null,
 *     enabled: bool,
 *     usable: bool,
 *     refusal: string|null,
 *     refusedSince: string|null,
 *     lastCall: array{at: string, outcome: string}|null
 * }
 */
class ConnectionAnswer
{
    /**
     * @param ModuleSettingsInterface $moduleSettings
     * @param ProviderRegistryInterface $providers
     * @param ProviderPresentationsInterface $presentations
     * @param ProviderStatusInterface $statuses
     * @param ProviderHealthView $health
     * @param ProviderActivityInterface $activity
     * @param UtcTimes $times
     */
    public function __construct(
        private readonly ModuleSettingsInterface $moduleSettings,
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderPresentationsInterface $presentations,
        private readonly ProviderStatusInterface $statuses,
        private readonly ProviderHealthView $health,
        private readonly ProviderActivityInterface $activity,
        private readonly UtcTimes $times
    ) {
    }

    /**
     * The connection now
     *
     * @return Connection
     * @throws InvalidDeclarationException When the provider's presentation is declared wrong
     * @throws LocalizedException When the providers' health or the journal cannot be read
     */
    public function now(): array
    {
        $enabled = $this->moduleSettings->isEnabled();
        $writer = $this->moduleSettings->defaultProvider(Ability::Writing);
        $code = $writer === '' ? $this->moduleSettings->defaultProvider(Ability::Conversation) : $writer;
        if ($code === '') {
            return [
                'provider' => null,
                'enabled' => $enabled,
                'usable' => false,
                'refusal' => null,
                'refusedSince' => null,
                'lastCall' => null,
            ];
        }
        $status = $this->statuses->of($code);
        $lastCall = $this->activity->lastCall($code);

        return [
            'provider' => [
                'code' => $code,
                'label' => $this->providers->has($code) ? (string) __($this->providers->get($code)->getLabel()) : $code,
                'icon' => $this->presentations->of($code)->getIcon(),
            ],
            'enabled' => $enabled,
            'usable' => $status->isUsable(),
            'refusal' => $status->getRefusal()?->value,
            'refusedSince' => $this->times->ofOptional($this->health->refusedSince($code)),
            'lastCall' => $lastCall === null ? null : [
                'at' => $this->times->ofStored($lastCall->getCreatedAt()),
                'outcome' => $lastCall->getOutcome()->value,
            ],
        ];
    }
}
