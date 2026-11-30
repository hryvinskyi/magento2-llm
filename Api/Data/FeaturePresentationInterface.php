<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * How the settings, the setup and the usage screens show a feature, as the module that registered it declared it.
 *
 * Valid by construction: the module label and the description are not blank, the icon matches ICON_PATTERN, the
 * typical token counts are 0 or more. The module label, the description, the places, the result note and the try
 * link's label are source phrases: returned exactly as declared, never translated here; the admin layer that
 * prints them translates them. What a feature leaves undeclared reads as the fallback FeaturePresentationsInterface
 * names.
 *
 * @api
 */
interface FeaturePresentationInterface
{
    /**
     * Grammar of an icon: a Material Symbols name, as for a provider
     */
    public const ICON_PATTERN = ProviderPresentationInterface::ICON_PATTERN;

    /**
     * The icon of a feature that declares none
     */
    public const DEFAULT_ICON = 'extension';

    /**
     * The name of the product the feature belongs to, as a source phrase
     *
     * @return string
     */
    public function getModuleLabel(): string;

    /**
     * The Material Symbols name of the feature's icon
     *
     * @return string
     */
    public function getIcon(): string;

    /**
     * What the feature does, as a source phrase
     *
     * @return string
     */
    public function getDescription(): string;

    /**
     * The screens the feature is used on, each a source phrase; empty when none is declared
     *
     * @return list<string>
     */
    public function getPlaces(): array;

    /**
     * What makes the feature run
     *
     * @return FeatureTrigger
     */
    public function getTrigger(): FeatureTrigger;

    /**
     * About how many tokens one request sends, for cost estimates; 0 when not known
     *
     * @return int
     */
    public function getTypicalInputTokens(): int;

    /**
     * About how many tokens one answer uses, for cost estimates; 0 when not known
     *
     * @return int
     */
    public function getTypicalOutputTokens(): int;

    /**
     * What happens to an answer, as a source phrase; empty when none is declared
     *
     * Such as "Shown in the form; saved only when the form is saved".
     *
     * @return string
     */
    public function getResultNote(): string;

    /**
     * Where the feature can be tried; null when none is declared
     *
     * @return TryLinkInterface|null
     */
    public function getTryLink(): ?TryLinkInterface;

    /**
     * An example of what one request sends; empty when none is declared
     *
     * Built by the declaring module's own code, as a real request would be.
     *
     * @return string
     */
    public function getSampleInput(): string;
}
