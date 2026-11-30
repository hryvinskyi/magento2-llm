<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Exception;

/**
 * A feature, provider or protocol adapter declared in `di.xml` is invalid.
 *
 * Thrown when the registry or pool that holds the declaration is built, so a bad declaration fails the first
 * request that needs it instead of misbehaving later. The reason is machine-readable (one of the REASON_*
 * constants); the message names the feature, provider or protocol and is never translated.
 *
 * @api
 */
class InvalidDeclarationException extends \LogicException
{
    public const REASON_FEATURE_KEY = 'feature_key';
    public const REASON_PROVIDER_CODE = 'provider_code';
    public const REASON_PROTOCOL = 'protocol';
    public const REASON_LABEL = 'label';
    public const REASON_ABILITY = 'ability';
    public const REASON_MODULE_NAME = 'module_name';
    public const REASON_DISCLOSURE = 'disclosure';
    public const REASON_DAILY_LIMIT = 'daily_limit';
    public const REASON_ENDPOINT = 'endpoint';
    public const REASON_MODEL = 'model';
    public const REASON_DEFINITION = 'definition';
    public const REASON_DUPLICATE = 'duplicate';
    public const REASON_MISMATCH = 'mismatch';
    public const REASON_ADAPTER = 'adapter';
    public const REASON_ICON = 'icon';
    public const REASON_KEY_HINT = 'key_hint';
    public const REASON_PRICE = 'price';
    public const REASON_RECOMMENDED = 'recommended';
    public const REASON_ALIAS = 'alias';
    public const REASON_DATE = 'date';
    public const REASON_ROUTE = 'route';
    public const REASON_TRIGGER = 'trigger';
    public const REASON_TOKENS = 'tokens';
    public const REASON_PLACES = 'places';

    /**
     * @param string $reason one of the REASON_* constants
     * @param string $message what was wrong and where it was declared, in plain English
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly string $reason,
        string $message,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The machine-readable reason: one of the REASON_* constants
     *
     * @return string
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
