<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Data\TryLinkInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Creates feature presentations and the try links they carry
 */
interface FeaturePresentationFactoryInterface
{
    /**
     * A feature presentation, every fallback already in place
     *
     * @param string $moduleLabel
     * @param string $icon
     * @param string $description
     * @param list<string> $places
     * @param FeatureTrigger $trigger
     * @param int $typicalInputTokens
     * @param int $typicalOutputTokens
     * @param string $resultNote
     * @param string $sampleInput
     * @param TryLinkInterface|null $tryLink
     * @return FeaturePresentationInterface
     * @throws InvalidDeclarationException when a value breaks the rules FeaturePresentationInterface states
     */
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
    ): FeaturePresentationInterface;

    /**
     * A try link
     *
     * @param string $route
     * @param string $label
     * @return TryLinkInterface
     * @throws InvalidDeclarationException when a value breaks the rules TryLinkInterface states
     */
    public function tryLink(string $route, string $label): TryLinkInterface;
}
