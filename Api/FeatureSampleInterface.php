<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

/**
 * An example of what one request of a feature sends, built by the module that registers the feature.
 *
 * Implemented by that module over its real request builder, so the example shown to the merchant is what the
 * feature would send, not a hand-written string. It is asked for when a screen shows the feature: it reads no
 * store data a person reading the screen may not see, and sends nothing.
 *
 * @api
 */
interface FeatureSampleInterface
{
    /**
     * The input of one example request
     *
     * @return string
     */
    public function sampleInput(): string;
}
