<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;

/**
 * The model a call to a provider names: the model a feature asks for, else the provider's model setting, else the
 * model the provider's module declares
 *
 * The one owner of that rule: the connection rule builds a call with it, and the screens that name a provider's
 * default model read it here.
 */
interface EffectiveModelInterface
{
    /**
     * The model a call names; empty when neither the override, the setting nor the declaration names one
     *
     * @param ProviderInterface $provider
     * @param string|null $override The model a feature asks for; null or empty for the provider's own
     * @return string
     */
    public function of(ProviderInterface $provider, ?string $override = null): string;
}
