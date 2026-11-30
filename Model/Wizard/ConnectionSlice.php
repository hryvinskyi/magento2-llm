<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Settings\ModuleSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;

/**
 * Reads the wizard's connection item from the store: the providers it offers, the stored connection — the writing
 * provider with its endpoint and models, the decision provider when it is another one, whether the module is
 * switched on — each offered provider's catalogue and manual prices, and where the wizard points once it is saved.
 *
 * @phpstan-import-type Named from ConnectionSliceInterface
 */
class ConnectionSlice implements ConnectionSliceInterface
{
    /**
     * @param ProviderOffers $offers
     * @param ProviderRegistryInterface $providers
     * @param ModuleSettingsInterface $moduleSettings
     * @param ProviderSettingsInterface $providerSettings
     * @param ConnectionLinks $links
     * @param CatalogueSlice $catalogues
     */
    public function __construct(
        private readonly ProviderOffers $offers,
        private readonly ProviderRegistryInterface $providers,
        private readonly ModuleSettingsInterface $moduleSettings,
        private readonly ProviderSettingsInterface $providerSettings,
        private readonly ConnectionLinks $links,
        private readonly CatalogueSlice $catalogues
    ) {
    }

    /**
     * @inheritDoc
     */
    public function build(): array
    {
        $writer = $this->moduleSettings->defaultProvider(Ability::Writing);
        $decider = $this->moduleSettings->defaultProvider(Ability::Decision);
        $offers = $this->offers->all();

        return [
            'providers' => $offers,
            'current' => [
                'provider' => $this->named($writer),
                'endpoint' => $writer === '' ? '' : $this->providerSettings->endpoint($writer),
                'model' => $writer === '' ? '' : $this->providerSettings->model($writer),
                'strongModel' => $writer === '' ? '' : $this->providerSettings->tierModel($writer, ModelTier::Stronger),
                'decisionProvider' => $decider === $writer ? null : $this->named($decider),
                'enabled' => $this->moduleSettings->isEnabled(),
            ],
            'catalogues' => $this->catalogues->forProviders(array_column($offers, 'code')),
            'links' => [
                'usage' => $this->links->usage(),
                'tryIt' => $this->links->tryIt(),
            ],
        ];
    }

    /**
     * A stored provider code with its name in the reader's language
     *
     * The code stands for the name of a provider no module declares any more; null for none.
     *
     * @param string $code
     * @return Named|null
     */
    private function named(string $code): ?array
    {
        if ($code === '') {
            return null;
        }
        $label = $this->providers->has($code) ? (string) __($this->providers->get($code)->getLabel()) : $code;

        return ['code' => $code, 'label' => $label];
    }
}
