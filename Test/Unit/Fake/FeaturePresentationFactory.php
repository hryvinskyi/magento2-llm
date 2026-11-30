<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Data\TryLinkInterface;
use Hryvinskyi\Llm\Model\Data\FeaturePresentation;
use Hryvinskyi\Llm\Model\Data\TryLink;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentationFactoryInterface;

/**
 * Builds real feature presentations and try links without the object manager
 */
class FeaturePresentationFactory implements FeaturePresentationFactoryInterface
{
    public function create(
        string $moduleLabel,
        string $icon,
        string $description,
        array $places,
        FeatureTrigger $trigger,
        int $typicalInputTokens,
        int $typicalOutputTokens,
        string $resultNote,
        string $sampleInput,
        ?TryLinkInterface $tryLink = null
    ): FeaturePresentationInterface {
        return new FeaturePresentation(
            $moduleLabel,
            $icon,
            $description,
            $places,
            $trigger,
            $typicalInputTokens,
            $typicalOutputTokens,
            $resultNote,
            $sampleInput,
            $tryLink
        );
    }

    public function tryLink(string $route, string $label): TryLinkInterface
    {
        return new TryLink($route, $label);
    }
}
