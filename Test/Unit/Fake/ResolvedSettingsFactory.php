<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Model\Data\ResolvedSettings;

/**
 * Builds real resolved settings without the object manager
 */
class ResolvedSettingsFactory implements ResolvedSettingsFactoryInterface
{
    public function enabled(
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds,
        int $dailyLimit
    ): ResolvedSettingsInterface {
        return new ResolvedSettings(true, $thresholds, $dailyLimit, $connection);
    }

    public function withoutConnection(
        bool $enabled,
        ThresholdsInterface $thresholds,
        int $dailyLimit
    ): ResolvedSettingsInterface {
        return new ResolvedSettings($enabled, $thresholds, $dailyLimit);
    }
}
