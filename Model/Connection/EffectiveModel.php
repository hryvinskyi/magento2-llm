<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;

/**
 * Reads the model a call names from the override, the provider's model setting and the provider's declaration, in that
 * order; a blank override and an empty setting count as not given
 */
class EffectiveModel implements EffectiveModelInterface
{
    /**
     * @param ProviderSettingsInterface $settings
     */
    public function __construct(
        private readonly ProviderSettingsInterface $settings
    ) {
    }

    /**
     * @inheritDoc
     */
    public function of(ProviderInterface $provider, ?string $override = null): string
    {
        $override = trim((string) $override);
        if ($override !== '') {
            return $override;
        }
        $setting = $this->settings->model($provider->getCode());

        return $setting !== '' ? $setting : $provider->getDefaultModel();
    }
}
