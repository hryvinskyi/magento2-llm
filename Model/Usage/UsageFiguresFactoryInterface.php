<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;

/**
 * Creates the values the usage read side returns; one value per method, nothing computed
 */
interface UsageFiguresFactoryInterface
{
    /**
     * Which lines a page of the log holds
     *
     * @param bool $failedOnly
     * @param string $featureKey empty for every feature
     * @return CallFilter
     * @throws InvalidRequestException when the feature key is outside the grammar
     */
    public function callFilter(bool $failedOnly = false, string $featureKey = ''): CallFilter;

    /**
     * One journal line without its texts
     *
     * @param int $callId
     * @param string $createdAt
     * @param string $featureKey
     * @param string $providerCode
     * @param string $model
     * @param Outcome $outcome
     * @param string $reason
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $durationMs
     * @param bool $costEstimated
     * @param string $actor
     * @param string $subject
     * @param int|null $costNano
     * @param PriceSource|null $costSource
     * @param int|null $actorUserId
     * @return CallLine
     */
    public function callLine(
        int $callId,
        string $createdAt,
        string $featureKey,
        string $providerCode,
        string $model,
        Outcome $outcome,
        string $reason,
        int $inputTokens,
        int $outputTokens,
        int $durationMs,
        bool $costEstimated,
        string $actor,
        string $subject,
        ?int $costNano = null,
        ?PriceSource $costSource = null,
        ?int $actorUserId = null
    ): CallLine;

    /**
     * One page of the log
     *
     * @param list<CallLine> $lines
     * @param int $monthCalls
     * @param int $monthFailed
     * @param int|null $nextBeforeCallId
     * @return CallLogPage
     */
    public function callLogPage(
        array $lines,
        int $monthCalls,
        int $monthFailed,
        ?int $nextBeforeCallId = null
    ): CallLogPage;

    /**
     * One journal line with its texts
     *
     * @param CallLine $line
     * @param bool $textsPurged
     * @param string|null $input
     * @param string|null $instructions
     * @param string|null $answer
     * @return CallDetail
     */
    public function callDetail(
        CallLine $line,
        bool $textsPurged,
        ?string $input = null,
        ?string $instructions = null,
        ?string $answer = null
    ): CallDetail;

    /**
     * What a month counted and spent
     *
     * @param string $month
     * @param int $calls
     * @param int $failed
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $unpriced
     * @param int $spentNano
     * @param AtLimitPolicy $policy
     * @param string $resetsAt
     * @param int $projectedNano
     * @param int|null $budgetNano
     * @param float|null $shareUsed
     * @param string|null $runsOutOn
     * @return MonthFigures
     */
    public function monthFigures(
        string $month,
        int $calls,
        int $failed,
        int $inputTokens,
        int $outputTokens,
        int $unpriced,
        int $spentNano,
        AtLimitPolicy $policy,
        string $resetsAt,
        int $projectedNano,
        ?int $budgetNano = null,
        ?float $shareUsed = null,
        ?string $runsOutOn = null
    ): MonthFigures;

    /**
     * What one feature counted in a month
     *
     * @param string $featureKey
     * @param string $label
     * @param int $calls
     * @param int $failed
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $costNano
     * @param int $unpriced
     * @return FeatureFigures
     */
    public function featureFigures(
        string $featureKey,
        string $label,
        int $calls,
        int $failed,
        int $inputTokens,
        int $outputTokens,
        int $costNano,
        int $unpriced
    ): FeatureFigures;

    /**
     * What one day counted
     *
     * @param string $day
     * @param int $calls
     * @param int $costNano
     * @return DayFigures
     */
    public function dayFigures(string $day, int $calls, int $costNano): DayFigures;

    /**
     * A provider's newest call
     *
     * @param string $createdAt
     * @param Outcome $outcome
     * @return LastCall
     */
    public function lastCall(string $createdAt, Outcome $outcome): LastCall;
}
