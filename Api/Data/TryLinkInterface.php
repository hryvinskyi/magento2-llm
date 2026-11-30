<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Where a merchant can try a feature: an admin screen of the module that registered it.
 *
 * The AI module never names a consumer's screen itself; the feature's declaration does. Valid by construction:
 * the route matches ROUTE_PATTERN and the label is not blank. The label is a source phrase, translated by the
 * admin layer that prints it; the route is turned into an address by that layer, which adds the admin's own key.
 *
 * @api
 */
interface TryLinkInterface
{
    /**
     * Grammar of an admin route path: `front/controller/action`, lower case
     */
    public const ROUTE_PATTERN = '#^[a-z][a-z0-9_]{0,63}/[a-z][a-z0-9_]{0,63}/[a-z][a-z0-9_]{0,63}$#D';

    /**
     * The admin route path, `front/controller/action`
     *
     * @return string
     */
    public function getRoute(): string;

    /**
     * What the pointer says, as declared (a source phrase)
     *
     * @return string
     */
    public function getLabel(): string;
}
