<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;

/**
 * How one feature is served now; built through ResolvedSettingsFactoryInterface.
 *
 * The connection comes last and defaults to null, so the factory adapter leaves it out when there is none: the
 * compiled object manager reads a null it is handed for a class-typed parameter as "not given" and injects an
 * instance.
 */
class ResolvedSettings implements ResolvedSettingsInterface
{
    /**
     * @param bool $enabled
     * @param ThresholdsInterface $thresholds
     * @param int $dailyLimit
     * @param ConnectionInterface|null $connection
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly bool $enabled,
        private readonly ThresholdsInterface $thresholds,
        private readonly int $dailyLimit,
        private readonly ?ConnectionInterface $connection = null
    ) {
        if ($dailyLimit < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_DAILY_LIMIT,
                sprintf('A daily limit is 0 (none) or more, %d given.', $dailyLimit)
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @inheritDoc
     */
    public function getConnection(): ?ConnectionInterface
    {
        return $this->connection;
    }

    /**
     * @inheritDoc
     */
    public function getThresholds(): ThresholdsInterface
    {
        return $this->thresholds;
    }

    /**
     * @inheritDoc
     */
    public function getDailyLimit(): int
    {
        return $this->dailyLimit;
    }
}
