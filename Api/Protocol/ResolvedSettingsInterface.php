<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;

/**
 * Everything the core needs to serve one feature now: whether it is on, the connection that serves it, its
 * thresholds and its daily limit.
 *
 * Protocol side only: it carries the connection, so a consumer of the decision maker or the text writer never
 * receives one.
 *
 * @api
 */
interface ResolvedSettingsInterface
{
    /**
     * Whether the feature is switched on
     *
     * @return bool
     */
    public function isEnabled(): bool;

    /**
     * The connection that serves the feature
     *
     * Null when none can be built: no provider, model or credential, or a credential bound to another endpoint.
     *
     * @return ConnectionInterface|null
     */
    public function getConnection(): ?ConnectionInterface;

    /**
     * The thresholds that turn the feature's answers into verdicts
     *
     * @return ThresholdsInterface
     */
    public function getThresholds(): ThresholdsInterface;

    /**
     * Attempts (requests sent, retries included) the feature may make per UTC day; 0 means no limit
     *
     * @return int
     */
    public function getDailyLimit(): int;
}
