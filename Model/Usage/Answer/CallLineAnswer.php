<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Model\Usage\CallLine;

/**
 * One journal line as a row of the Usage page's request log
 *
 * Every value is data the page prints as text: the subject the feature labelled the call with (cleaned when it was
 * journaled, never markup), the model id (a model name by its grammar), the codes, the numbers. A line of a feature no
 * module registers any more is named by its key. The tokens count as reported when the provider reported any; the
 * cost is null for a call that had no price, and `priceSource` says where the price of a priced one came from. A line
 * that was not answered carries its reason worded from the code alone.
 *
 * @phpstan-type Line array{
 *     id: int,
 *     at: string,
 *     feature: array{key: string, label: string},
 *     subject: string,
 *     provider: string,
 *     model: string,
 *     inputTokens: int,
 *     outputTokens: int,
 *     tokensReported: bool,
 *     costNano: int|null,
 *     estimated: bool,
 *     priceSource: string|null,
 *     durationMs: int,
 *     outcome: string,
 *     reason: string,
 *     reasonText: string|null
 * }
 */
class CallLineAnswer
{
    /**
     * @param FeatureRegistryInterface $features
     * @param ReasonWording $reasons
     * @param UtcTimes $times
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly ReasonWording $reasons,
        private readonly UtcTimes $times
    ) {
    }

    /**
     * The line as a row of the log
     *
     * @param CallLine $line
     * @return Line
     */
    public function of(CallLine $line): array
    {
        $outcome = $line->getOutcome();

        return [
            'id' => $line->getCallId(),
            'at' => $this->times->ofStored($line->getCreatedAt()),
            'feature' => ['key' => $line->getFeatureKey(), 'label' => $this->featureLabel($line->getFeatureKey())],
            'subject' => $line->getSubject(),
            'provider' => $line->getProviderCode(),
            'model' => $line->getModel(),
            'inputTokens' => $line->getInputTokens(),
            'outputTokens' => $line->getOutputTokens(),
            'tokensReported' => $line->getInputTokens() > 0 || $line->getOutputTokens() > 0,
            'costNano' => $line->getCostNano(),
            'estimated' => $line->isCostEstimated(),
            'priceSource' => $line->getCostSource()?->value,
            'durationMs' => $line->getDurationMs(),
            'outcome' => $outcome->value,
            'reason' => $line->getReason(),
            'reasonText' => $outcome->isAnswered() ? null : $this->reasons->phraseFor($line->getReason()),
        ];
    }

    /**
     * A feature's name in the reader's language; the key of a feature no module registers any more
     *
     * @param string $featureKey
     * @return string
     */
    public function featureLabel(string $featureKey): string
    {
        return $this->features->has($featureKey)
            ? (string) __($this->features->get($featureKey)->getLabel())
            : $featureKey;
    }
}
