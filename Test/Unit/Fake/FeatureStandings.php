<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Data\ResolvedSettings;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Settings\FeatureStanding;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;

/**
 * The standing of one feature, `test_feature`, as the test sets it: served over a connection, or stopped. Any other
 * key is unknown.
 */
class FeatureStandings implements FeatureStandingsInterface
{
    /**
     * @var FeatureStanding
     */
    public FeatureStanding $standing;

    /**
     * @param ConnectionInterface $connection
     * @param int $dailyLimit
     */
    public function __construct(
        private readonly ConnectionInterface $connection,
        private int $dailyLimit = 50
    ) {
        $this->served();
    }

    /**
     * Serve the feature over the connection, with a daily limit
     *
     * @param int|null $dailyLimit null keeps the one set before
     * @return void
     */
    public function served(?int $dailyLimit = null): void
    {
        $this->dailyLimit = $dailyLimit ?? $this->dailyLimit;
        $this->standing = new FeatureStanding(
            new ResolvedSettings(true, new Thresholds(0.85, 0.15), $this->dailyLimit, $this->connection),
            $this->connection->getProvider()->getCode()
        );
    }

    /**
     * Stop the feature before the money and the daily limit
     *
     * @param FeatureState $stop
     * @return void
     */
    public function stopped(FeatureState $stop): void
    {
        $enabled = $stop !== FeatureState::ModuleOff && $stop !== FeatureState::FeatureOff;
        $this->standing = new FeatureStanding(
            new ResolvedSettings($enabled, new Thresholds(0.85, 0.15), $this->dailyLimit),
            $enabled ? $this->connection->getProvider()->getCode() : '',
            $stop
        );
    }

    public function standing(string $featureKey): FeatureStanding
    {
        if ($featureKey !== 'test_feature') {
            throw new UnknownFeatureException($featureKey);
        }

        return $this->standing;
    }
}
