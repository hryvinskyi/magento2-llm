<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;

/**
 * How the screens show each registered feature, as the module that registered it declared it.
 *
 * A feature declared as a virtual type of `Hryvinskyi\Llm\Model\Feature\Feature` declares its presentation with
 * the optional arguments `moduleLabel`, `icon`, `description`, `places`, `trigger`, `typicalInputTokens`,
 * `typicalOutputTokens`, `resultNote`, `tryRoute`, `tryLabel` and `sample`. What is not declared — and everything,
 * for a feature built another way — reads as the fallback: the module label is the module name, the icon
 * FeaturePresentationInterface::DEFAULT_ICON, the description the disclosure, no places, trigger `button`, token
 * counts 0, no result note, no try link and no sample input.
 *
 * Nothing is translated here: every phrase is returned as declared.
 *
 * @api
 */
interface FeaturePresentationsInterface
{
    /**
     * The presentation of a registered feature
     *
     * @param string $featureKey
     * @return FeaturePresentationInterface
     * @throws UnknownFeatureException when no feature is registered under the key
     */
    public function of(string $featureKey): FeaturePresentationInterface;
}
