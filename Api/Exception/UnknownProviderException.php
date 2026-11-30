<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Exception;

/**
 * No provider is registered under the code asked for.
 *
 * Code that reads a stored provider code asks `has()` first: a provider whose module was removed is an expected
 * situation there, and the feature answers `not_configured` instead.
 *
 * @api
 */
class UnknownProviderException extends \InvalidArgumentException
{
    public const REASON = 'unknown_provider';

    /**
     * @param string $providerCode
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly string $providerCode,
        ?\Throwable $previous = null
    ) {
        parent::__construct(sprintf('No provider is registered under the code "%s".', $providerCode), 0, $previous);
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
     * The code that was asked for
     *
     * @return string
     */
    public function getProviderCode(): string
    {
        return $this->providerCode;
    }
}
