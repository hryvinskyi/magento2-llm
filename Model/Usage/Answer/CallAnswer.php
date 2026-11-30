<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\FeaturePresentationsInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Usage\CallDetail;
use Hryvinskyi\Llm\Model\Usage\CallDetailInterface;
use Hryvinskyi\Llm\Model\Usage\CallLine;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Phrase;

/**
 * One request as the Usage page's drawer shows it: its row, what was sent (the input, and a writing's instructions),
 * what came back, and the facts worded here — the model and which of the provider's models it is now, the notes beside
 * the cost, who asked, the result, the explanation of a request that was not answered, and the feature's own note on
 * what it sends
 *
 * The texts are passed whole, as the journal kept them (redacted of credentials, at most the journal's cap): the page
 * prints them as text. A request that was not answered carries nothing that came back. The result of an answered
 * request is the feature's own note on what happens to an answer; the AI module promises nothing on a feature's
 * behalf, and its privacy note is the feature's disclosure.
 *
 * @phpstan-import-type Line from CallLineAnswer
 * @phpstan-type Detail array{
 *     line: Line,
 *     sent: string|null,
 *     instructions: string|null,
 *     cameBack: string|null,
 *     textsPurged: bool,
 *     provider: array{code: string, label: string},
 *     model: array{name: string, tier: string|null, text: string},
 *     costNotes: list<string>,
 *     actor: array{kind: string, text: string},
 *     result: string,
 *     explanation: string|null,
 *     privacyNote: string
 * }
 */
class CallAnswer
{
    /**
     * @param CallDetailInterface $details
     * @param CallLineAnswer $lines
     * @param FeatureRegistryInterface $features
     * @param FeaturePresentationsInterface $presentations
     * @param ProviderRegistryInterface $providers
     * @param ProviderModels $models
     * @param ReasonWording $reasons
     * @param FailureExplanation $explanations
     * @param ActorWording $actors
     */
    public function __construct(
        private readonly CallDetailInterface $details,
        private readonly CallLineAnswer $lines,
        private readonly FeatureRegistryInterface $features,
        private readonly FeaturePresentationsInterface $presentations,
        private readonly ProviderRegistryInterface $providers,
        private readonly ProviderModels $models,
        private readonly ReasonWording $reasons,
        private readonly FailureExplanation $explanations,
        private readonly ActorWording $actors
    ) {
    }

    /**
     * The request with its texts and facts
     *
     * @param int $callId
     * @return Detail
     * @throws NoSuchEntityException When the journal has no line with the id
     * @throws LocalizedException When the journal cannot be reached
     */
    public function get(int $callId): array
    {
        return $this->of($this->details->get($callId));
    }

    /**
     * A journal line with its texts, as the drawer shows it
     *
     * @param CallDetail $detail
     * @return Detail
     */
    public function of(CallDetail $detail): array
    {
        $line = $detail->getLine();
        $outcome = $line->getOutcome();
        $answered = $outcome->isAnswered();

        return [
            'line' => $this->lines->of($line),
            'sent' => $detail->getInput(),
            'instructions' => $detail->getInstructions(),
            'cameBack' => $answered ? $detail->getAnswer() : null,
            'textsPurged' => $detail->areTextsPurged(),
            'provider' => ['code' => $line->getProviderCode(), 'label' => $this->providerLabel($line)],
            'model' => $this->model($line),
            'costNotes' => $this->costNotes($line),
            'actor' => ['kind' => $line->getActor(), 'text' => $this->actors->phraseFor($line->getActor())],
            'result' => $answered
                ? $this->resultNote($line->getFeatureKey())
                : (string) __('Failed: %1', $this->reasons->phraseFor($line->getReason())),
            'explanation' => $this->explanations->explain($outcome, $line->getReason()),
            'privacyNote' => $this->privacyNote($line->getFeatureKey()),
        ];
    }

    /**
     * The model the request named, which of the provider's models it is now, and the two as one phrase
     *
     * @param CallLine $line
     * @return array{name: string, tier: string|null, text: string}
     */
    private function model(CallLine $line): array
    {
        $name = $line->getModel();
        $tier = $this->models->tierOf($line->getProviderCode(), $name);

        return [
            'name' => $name,
            'tier' => $tier?->value,
            'text' => $tier === null ? $name : (string) $this->tierPhrases($name)[$tier->value],
        ];
    }

    /**
     * A model's name with which of the provider's models it is, for each tier
     *
     * @param string $name
     * @return array<string, Phrase>
     */
    private function tierPhrases(string $name): array
    {
        return [
            ModelTier::Default->value => __('%1 (default model)', $name),
            ModelTier::Stronger->value => __('%1 (stronger model)', $name),
        ];
    }

    /**
     * What the drawer says beside the cost
     *
     * Estimated from what was sent, at the prices the admin entered, or not known at all.
     *
     * @param CallLine $line
     * @return list<string>
     */
    private function costNotes(CallLine $line): array
    {
        if ($line->getCostNano() === null) {
            return [(string) __('price not known')];
        }
        $notes = [];
        if ($line->isCostEstimated()) {
            $notes[] = (string) __('estimated from what was sent');
        }
        if ($line->getCostSource() === PriceSource::Manual) {
            $notes[] = (string) __('at the prices you entered');
        }

        return $notes;
    }

    /**
     * The provider's name in the reader's language; the code of a provider no module declares any more
     *
     * @param CallLine $line
     * @return string
     */
    private function providerLabel(CallLine $line): string
    {
        $code = $line->getProviderCode();

        return $code !== '' && $this->providers->has($code)
            ? (string) __($this->providers->get($code)->getLabel())
            : $code;
    }

    /**
     * The feature's own note on what happens to an answer, in the reader's language
     *
     * Empty for a feature that declares none or that no module registers any more.
     *
     * @param string $featureKey
     * @return string
     */
    private function resultNote(string $featureKey): string
    {
        return $this->features->has($featureKey)
            ? $this->translated($this->presentations->of($featureKey)->getResultNote())
            : '';
    }

    /**
     * The feature's own sentence on what leaves the store when it runs, in the reader's language
     *
     * Empty for a feature no module registers any more.
     *
     * @param string $featureKey
     * @return string
     */
    private function privacyNote(string $featureKey): string
    {
        return $this->features->has($featureKey)
            ? $this->translated($this->features->get($featureKey)->getDisclosure())
            : '';
    }

    /**
     * A declared source phrase in the reader's language; empty stays empty
     *
     * @param string $phrase
     * @return string
     */
    private function translated(string $phrase): string
    {
        return $phrase === '' ? '' : (string) __($phrase);
    }
}
