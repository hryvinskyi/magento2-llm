<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Exception;

use Hryvinskyi\Llm\Api\Data\FeatureSettingRefusal;

/**
 * A feature setting is refused when it is saved.
 *
 * The reason is machine-readable; the message names the feature in plain English for a log and is never
 * translated. The admin layer that saves a setting shows its own wording for the reason.
 *
 * @api
 */
class InvalidFeatureSettingException extends \InvalidArgumentException
{
    /**
     * @param FeatureSettingRefusal $reason
     * @param string $message
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly FeatureSettingRefusal $reason,
        string $message,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The machine-readable reason
     *
     * @return FeatureSettingRefusal
     */
    public function getReason(): FeatureSettingRefusal
    {
        return $this->reason;
    }
}
