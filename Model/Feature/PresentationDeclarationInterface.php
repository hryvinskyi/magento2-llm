<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\FeatureSampleInterface;

/**
 * What a feature declared about its presentation, as declared: an empty text means "not declared", and the
 * presentation reader puts the fallback in its place.
 */
interface PresentationDeclarationInterface
{
    /**
     * The declared product name; empty when not declared
     *
     * @return string
     */
    public function getDeclaredModuleLabel(): string;

    /**
     * The declared icon; empty when not declared
     *
     * @return string
     */
    public function getDeclaredIcon(): string;

    /**
     * The declared description; empty when not declared
     *
     * @return string
     */
    public function getDeclaredDescription(): string;

    /**
     * The declared places
     *
     * @return list<string>
     */
    public function getDeclaredPlaces(): array;

    /**
     * The declared trigger
     *
     * @return FeatureTrigger
     */
    public function getDeclaredTrigger(): FeatureTrigger;

    /**
     * The declared typical input tokens; 0 when not declared
     *
     * @return int
     */
    public function getDeclaredTypicalInputTokens(): int;

    /**
     * The declared typical output tokens; 0 when not declared
     *
     * @return int
     */
    public function getDeclaredTypicalOutputTokens(): int;

    /**
     * The declared result note; empty when not declared
     *
     * @return string
     */
    public function getDeclaredResultNote(): string;

    /**
     * The declared admin route to try the feature on; empty when not declared
     *
     * @return string
     */
    public function getDeclaredTryRoute(): string;

    /**
     * The declared label of that route; empty when not declared
     *
     * @return string
     */
    public function getDeclaredTryLabel(): string;

    /**
     * The declared sample builder; null when not declared
     *
     * @return FeatureSampleInterface|null
     */
    public function getDeclaredSample(): ?FeatureSampleInterface;
}
