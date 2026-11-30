<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Usage\CallDetail;
use Hryvinskyi\Llm\Model\Usage\CallDetailFactory;
use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\CallFilterFactory;
use Hryvinskyi\Llm\Model\Usage\CallLine;
use Hryvinskyi\Llm\Model\Usage\CallLineFactory;
use Hryvinskyi\Llm\Model\Usage\CallLogPage;
use Hryvinskyi\Llm\Model\Usage\CallLogPageFactory;
use Hryvinskyi\Llm\Model\Usage\DayFigures;
use Hryvinskyi\Llm\Model\Usage\DayFiguresFactory;
use Hryvinskyi\Llm\Model\Usage\FeatureFigures;
use Hryvinskyi\Llm\Model\Usage\FeatureFiguresFactory;
use Hryvinskyi\Llm\Model\Usage\LastCall;
use Hryvinskyi\Llm\Model\Usage\LastCallFactory;
use Hryvinskyi\Llm\Model\Usage\MonthFigures;
use Hryvinskyi\Llm\Model\Usage\MonthFiguresFactory;
use Hryvinskyi\Llm\Model\Usage\UsageFiguresFactoryInterface;

/**
 * Creates the usage read side's values through the factories Magento generates for them.
 *
 * A value that is not known is left out rather than passed as null, as for every nullable parameter of a value the
 * container builds.
 */
class UsageFiguresFactoryAdapter implements UsageFiguresFactoryInterface
{
    /**
     * @param CallFilterFactory $filterFactory
     * @param CallLineFactory $lineFactory
     * @param CallLogPageFactory $pageFactory
     * @param CallDetailFactory $detailFactory
     * @param MonthFiguresFactory $monthFactory
     * @param FeatureFiguresFactory $featureFactory
     * @param DayFiguresFactory $dayFactory
     * @param LastCallFactory $lastCallFactory
     */
    public function __construct(
        private readonly CallFilterFactory $filterFactory,
        private readonly CallLineFactory $lineFactory,
        private readonly CallLogPageFactory $pageFactory,
        private readonly CallDetailFactory $detailFactory,
        private readonly MonthFiguresFactory $monthFactory,
        private readonly FeatureFiguresFactory $featureFactory,
        private readonly DayFiguresFactory $dayFactory,
        private readonly LastCallFactory $lastCallFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function callFilter(bool $failedOnly = false, string $featureKey = ''): CallFilter
    {
        return $this->filterFactory->create(['failedOnly' => $failedOnly, 'featureKey' => $featureKey]);
    }

    /**
     * @inheritDoc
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
    ): CallLine {
        return $this->lineFactory->create($this->known([
            'callId' => $callId,
            'createdAt' => $createdAt,
            'featureKey' => $featureKey,
            'providerCode' => $providerCode,
            'model' => $model,
            'outcome' => $outcome,
            'reason' => $reason,
            'inputTokens' => $inputTokens,
            'outputTokens' => $outputTokens,
            'durationMs' => $durationMs,
            'costEstimated' => $costEstimated,
            'actor' => $actor,
            'subject' => $subject,
            'costNano' => $costNano,
            'costSource' => $costSource,
            'actorUserId' => $actorUserId,
        ]));
    }

    /**
     * @inheritDoc
     */
    public function callLogPage(
        array $lines,
        int $monthCalls,
        int $monthFailed,
        ?int $nextBeforeCallId = null
    ): CallLogPage {
        return $this->pageFactory->create($this->known([
            'lines' => $lines,
            'monthCalls' => $monthCalls,
            'monthFailed' => $monthFailed,
            'nextBeforeCallId' => $nextBeforeCallId,
        ]));
    }

    /**
     * @inheritDoc
     */
    public function callDetail(
        CallLine $line,
        bool $textsPurged,
        ?string $input = null,
        ?string $instructions = null,
        ?string $answer = null
    ): CallDetail {
        return $this->detailFactory->create($this->known([
            'line' => $line,
            'textsPurged' => $textsPurged,
            'input' => $input,
            'instructions' => $instructions,
            'answer' => $answer,
        ]));
    }

    /**
     * @inheritDoc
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
    ): MonthFigures {
        return $this->monthFactory->create($this->known([
            'month' => $month,
            'calls' => $calls,
            'failed' => $failed,
            'inputTokens' => $inputTokens,
            'outputTokens' => $outputTokens,
            'unpriced' => $unpriced,
            'spentNano' => $spentNano,
            'policy' => $policy,
            'resetsAt' => $resetsAt,
            'projectedNano' => $projectedNano,
            'budgetNano' => $budgetNano,
            'shareUsed' => $shareUsed,
            'runsOutOn' => $runsOutOn,
        ]));
    }

    /**
     * @inheritDoc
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
    ): FeatureFigures {
        return $this->featureFactory->create([
            'featureKey' => $featureKey,
            'label' => $label,
            'calls' => $calls,
            'failed' => $failed,
            'inputTokens' => $inputTokens,
            'outputTokens' => $outputTokens,
            'costNano' => $costNano,
            'unpriced' => $unpriced,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function dayFigures(string $day, int $calls, int $costNano): DayFigures
    {
        return $this->dayFactory->create(['day' => $day, 'calls' => $calls, 'costNano' => $costNano]);
    }

    /**
     * @inheritDoc
     */
    public function lastCall(string $createdAt, Outcome $outcome): LastCall
    {
        return $this->lastCallFactory->create(['createdAt' => $createdAt, 'outcome' => $outcome]);
    }

    /**
     * The arguments without those that are null
     *
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    private function known(array $arguments): array
    {
        return array_filter($arguments, static fn (mixed $value): bool => $value !== null);
    }
}
