<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterfaceFactory;

/**
 * Creates resolved settings through the factory Magento generates for ResolvedSettingsInterface.
 *
 * Settings without a connection leave the connection out rather than passing null: the compiled object manager
 * reads a null handed to a class-typed parameter as "not given" and injects an instance.
 */
class ResolvedSettingsFactoryAdapter implements ResolvedSettingsFactoryInterface
{
    /**
     * @param ResolvedSettingsInterfaceFactory $settingsFactory
     */
    public function __construct(
        private readonly ResolvedSettingsInterfaceFactory $settingsFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function enabled(
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds,
        int $dailyLimit
    ): ResolvedSettingsInterface {
        return $this->settingsFactory->create([
            'enabled' => true,
            'thresholds' => $thresholds,
            'dailyLimit' => $dailyLimit,
            'connection' => $connection,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function withoutConnection(
        bool $enabled,
        ThresholdsInterface $thresholds,
        int $dailyLimit
    ): ResolvedSettingsInterface {
        return $this->settingsFactory->create([
            'enabled' => $enabled,
            'thresholds' => $thresholds,
            'dailyLimit' => $dailyLimit,
        ]);
    }
}
