<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * How the settings screens show a provider: a line about it, an icon, a placeholder for its key, where a key is
 * made, and its place in a list.
 *
 * Declared as `presentation` inside the provider's item of the provider registry. Valid by construction: the icon
 * matches ICON_PATTERN, the key hint is at most KEY_HINT_MAX_LENGTH printable ASCII characters. The description and
 * the console hint are source phrases, translated by the admin layer that prints them. A provider declared without
 * a presentation has an empty description, the icon DEFAULT_ICON, empty hints and sort order 0.
 *
 * @api
 */
interface ProviderPresentationInterface
{
    /**
     * Grammar of an icon: a Material Symbols name
     */
    public const ICON_PATTERN = '/^[a-z0-9_]{1,40}$/D';

    /**
     * The icon of a provider that declares none
     */
    public const DEFAULT_ICON = 'cloud';

    /**
     * The longest key hint, in characters
     */
    public const KEY_HINT_MAX_LENGTH = 24;

    /**
     * One line about the provider, as a source phrase; empty when none is declared
     *
     * @return string
     */
    public function getDescription(): string;

    /**
     * The Material Symbols name of the provider's icon
     *
     * @return string
     */
    public function getIcon(): string;

    /**
     * A placeholder for the key field, such as a key's usual prefix; never a real key; empty when none is declared
     *
     * @return string
     */
    public function getKeyHint(): string;

    /**
     * Where a key for the provider is made, as a source phrase; empty when none is declared
     *
     * @return string
     */
    public function getConsoleHint(): string;

    /**
     * The provider's place in a list: lower first
     *
     * @return int
     */
    public function getSortOrder(): int;
}
