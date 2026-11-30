<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\FeaturePresentationsInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\FeatureSampleInterface;
use Psr\Log\LoggerInterface;

/**
 * The presentation of each registered feature: what its declaration says, with the fallback in place of what it
 * leaves out.
 *
 * A feature built another way than as the core's declared feature declares nothing, and reads as the fallback
 * throughout. The sample is asked for each time a presentation is read; a sample that fails gives no sample input
 * and is logged with the feature's key and the failure's class only, since its message may hold store data.
 */
class FeaturePresentations implements FeaturePresentationsInterface
{
    /**
     * @param FeatureRegistryInterface $features
     * @param FeaturePresentationFactoryInterface $presentations
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly FeaturePresentationFactoryInterface $presentations,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritDoc
     */
    public function of(string $featureKey): FeaturePresentationInterface
    {
        $feature = $this->features->get($featureKey);

        return $feature instanceof PresentationDeclarationInterface
            ? $this->declared($feature, $feature)
            : $this->fallback($feature);
    }

    /**
     * The presentation a feature declares, the fallback in place of what it leaves out
     *
     * @param FeatureInterface $feature
     * @param PresentationDeclarationInterface $declaration
     * @return FeaturePresentationInterface
     */
    private function declared(
        FeatureInterface $feature,
        PresentationDeclarationInterface $declaration
    ): FeaturePresentationInterface {
        $route = $declaration->getDeclaredTryRoute();

        return $this->presentations->create(
            $this->orElse($declaration->getDeclaredModuleLabel(), $feature->getModuleName()),
            $this->orElse($declaration->getDeclaredIcon(), FeaturePresentationInterface::DEFAULT_ICON),
            $this->orElse($declaration->getDeclaredDescription(), $feature->getDisclosure()),
            $declaration->getDeclaredPlaces(),
            $declaration->getDeclaredTrigger(),
            $declaration->getDeclaredTypicalInputTokens(),
            $declaration->getDeclaredTypicalOutputTokens(),
            $declaration->getDeclaredResultNote(),
            $this->sampleInput($feature->getKey(), $declaration->getDeclaredSample()),
            $route === '' ? null : $this->presentations->tryLink($route, $declaration->getDeclaredTryLabel())
        );
    }

    /**
     * The presentation of a feature that declares none
     *
     * @param FeatureInterface $feature
     * @return FeaturePresentationInterface
     */
    private function fallback(FeatureInterface $feature): FeaturePresentationInterface
    {
        return $this->presentations->create(
            $feature->getModuleName(),
            FeaturePresentationInterface::DEFAULT_ICON,
            $feature->getDisclosure(),
            [],
            FeatureTrigger::Button,
            0,
            0,
            '',
            ''
        );
    }

    /**
     * The declared phrase, or the fallback when it is blank
     *
     * @param string $declared
     * @param string $fallback
     * @return string
     */
    private function orElse(string $declared, string $fallback): string
    {
        return trim($declared) !== '' ? $declared : $fallback;
    }

    /**
     * What the sample builds; empty when there is none or it fails
     *
     * @param string $featureKey
     * @param FeatureSampleInterface|null $sample
     * @return string
     */
    private function sampleInput(string $featureKey, ?FeatureSampleInterface $sample): string
    {
        if ($sample === null) {
            return '';
        }
        try {
            return $sample->sampleInput();
        } catch (\Throwable $exception) {
            $this->logger->warning(
                'The sample of an AI feature could not be built.',
                ['feature' => $featureKey, 'exception_class' => $exception::class]
            );

            return '';
        }
    }
}
