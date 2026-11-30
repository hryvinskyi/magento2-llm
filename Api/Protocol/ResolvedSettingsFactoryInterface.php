<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates resolved settings
 *
 * @api
 */
interface ResolvedSettingsFactoryInterface
{
    /**
     * Settings of a feature that is on and has a connection
     *
     * @param ConnectionInterface $connection
     * @param ThresholdsInterface $thresholds
     * @param int $dailyLimit attempts per UTC day, 0 for no limit
     * @return ResolvedSettingsInterface
     * @throws InvalidRequestException when the daily limit is negative
     */
    public function enabled(
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds,
        int $dailyLimit
    ): ResolvedSettingsInterface;

    /**
     * Settings of a feature no connection can serve, switched on or off
     *
     * @param bool $enabled
     * @param ThresholdsInterface $thresholds
     * @param int $dailyLimit attempts per UTC day, 0 for no limit
     * @return ResolvedSettingsInterface
     * @throws InvalidRequestException when the daily limit is negative
     */
    public function withoutConnection(
        bool $enabled,
        ThresholdsInterface $thresholds,
        int $dailyLimit
    ): ResolvedSettingsInterface;
}
