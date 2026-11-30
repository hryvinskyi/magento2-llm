<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\Verdict;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Two thresholds, 0 ≤ noAt < yesAt ≤ 1; built through ThresholdsFactoryInterface
 */
class Thresholds implements ThresholdsInterface
{
    /**
     * @param float $yesAt
     * @param float $noAt
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly float $yesAt,
        private readonly float $noAt
    ) {
        if (is_nan($yesAt) || is_nan($noAt) || $noAt < 0.0 || $noAt >= $yesAt || $yesAt > 1.0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_THRESHOLDS,
                sprintf('Thresholds need 0 <= noAt < yesAt <= 1; got yesAt %F, noAt %F.', $yesAt, $noAt)
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getYesAt(): float
    {
        return $this->yesAt;
    }

    /**
     * @inheritDoc
     */
    public function getNoAt(): float
    {
        return $this->noAt;
    }

    /**
     * @inheritDoc
     */
    public function verdictOf(?float $probability): Verdict
    {
        if ($probability === null || is_nan($probability) || $probability < 0.0 || $probability > 1.0) {
            return Verdict::Uncertain;
        }
        if ($probability >= $this->yesAt) {
            return Verdict::Yes;
        }
        if ($probability <= $this->noAt) {
            return Verdict::No;
        }

        return Verdict::Uncertain;
    }
}
