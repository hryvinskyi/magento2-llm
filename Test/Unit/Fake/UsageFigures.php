<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Usage\CallDetail;
use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\CallLine;
use Hryvinskyi\Llm\Model\Usage\CallLogPage;
use Hryvinskyi\Llm\Model\Usage\DayFigures;
use Hryvinskyi\Llm\Model\Usage\FeatureFigures;
use Hryvinskyi\Llm\Model\Usage\LastCall;
use Hryvinskyi\Llm\Model\Usage\MonthFigures;
use Hryvinskyi\Llm\Model\Usage\UsageFiguresFactoryInterface;

/**
 * Builds the usage read side's real values without the object manager
 */
class UsageFigures implements UsageFiguresFactoryInterface
{
    public function callFilter(bool $failedOnly = false, string $featureKey = ''): CallFilter
    {
        return new CallFilter($failedOnly, $featureKey);
    }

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
    ): CallLine {
        return new CallLine(
            $callId,
            $createdAt,
            $featureKey,
            $providerCode,
            $model,
            $outcome,
            $reason,
            $inputTokens,
            $outputTokens,
            $durationMs,
            $costEstimated,
            $actor,
            $subject,
            $costNano,
            $costSource,
            $actorUserId
        );
    }

    public function callLogPage(
        array $lines,
        int $monthCalls,
        int $monthFailed,
        ?int $nextBeforeCallId = null
    ): CallLogPage {
        return new CallLogPage($lines, $monthCalls, $monthFailed, $nextBeforeCallId);
    }

    public function callDetail(
        CallLine $line,
        bool $textsPurged,
        ?string $input = null,
        ?string $instructions = null,
        ?string $answer = null
    ): CallDetail {
        return new CallDetail($line, $textsPurged, $input, $instructions, $answer);
    }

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
    ): MonthFigures {
        return new MonthFigures(
            $month,
            $calls,
            $failed,
            $inputTokens,
            $outputTokens,
            $unpriced,
            $spentNano,
            $policy,
            $resetsAt,
            $projectedNano,
            $budgetNano,
            $shareUsed,
            $runsOutOn
        );
    }

    public function featureFigures(
        string $featureKey,
        string $label,
        int $calls,
        int $failed,
        int $inputTokens,
        int $outputTokens,
        int $costNano,
        int $unpriced
    ): FeatureFigures {
        return new FeatureFigures(
            $featureKey,
            $label,
            $calls,
            $failed,
            $inputTokens,
            $outputTokens,
            $costNano,
            $unpriced
        );
    }

    public function dayFigures(string $day, int $calls, int $costNano): DayFigures
    {
        return new DayFigures($day, $calls, $costNano);
    }

    public function lastCall(string $createdAt, Outcome $outcome): LastCall
    {
        return new LastCall($createdAt, $outcome);
    }
}
