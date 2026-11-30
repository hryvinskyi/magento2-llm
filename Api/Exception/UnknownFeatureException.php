<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Exception;

/**
 * No feature is registered under the key asked for.
 *
 * A programming error: a module asks only for the features it registers itself.
 *
 * @api
 */
class UnknownFeatureException extends \InvalidArgumentException
{
    public const REASON = 'unknown_feature';

    /**
     * @param string $featureKey
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly string $featureKey,
        ?\Throwable $previous = null
    ) {
        parent::__construct(sprintf('No feature is registered under the key "%s".', $featureKey), 0, $previous);
    }

    /**
     * The machine-readable reason
     *
     * @return string
     */
    public function getReason(): string
    {
        return self::REASON;
    }

    /**
     * The key that was asked for
     *
     * @return string
     */
    public function getFeatureKey(): string
    {
        return $this->featureKey;
    }
}
