<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Which journal lines a page of the log holds: every line or only those of calls that were not answered, of every
 * feature or of one; built through UsageFiguresFactoryInterface
 */
class CallFilter
{
    /**
     * @param bool $failedOnly
     * @param string $featureKey empty for every feature
     * @throws InvalidRequestException when the feature key is outside the grammar
     */
    public function __construct(
        private readonly bool $failedOnly = false,
        private readonly string $featureKey = ''
    ) {
        if ($featureKey !== '' && preg_match(FeatureInterface::KEY_PATTERN, $featureKey) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_FEATURE_KEY,
                sprintf('A filter names a feature by a key matching %s, or none.', FeatureInterface::KEY_PATTERN)
            );
        }
    }

    /**
     * Whether only lines of calls that were not answered are held
     *
     * @return bool
     */
    public function isFailedOnly(): bool
    {
        return $this->failedOnly;
    }

    /**
     * The one feature whose lines are held; empty for every feature
     *
     * @return string
     */
    public function getFeatureKey(): string
    {
        return $this->featureKey;
    }
}
