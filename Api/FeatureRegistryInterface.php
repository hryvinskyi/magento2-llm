<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;

/**
 * The features other modules register through `di.xml`
 *
 * @api
 */
interface FeatureRegistryInterface
{
    /**
     * The feature registered under a key
     *
     * @param string $key
     * @return FeatureInterface
     * @throws UnknownFeatureException
     */
    public function get(string $key): FeatureInterface;

    /**
     * Whether a feature is registered under a key
     *
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool;

    /**
     * Every registered feature, by key
     *
     * @return array<string, FeatureInterface>
     */
    public function all(): array;
}
