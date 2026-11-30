<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Settings;

use Hryvinskyi\Llm\Api\Data\Ability;

/**
 * Reads the module's own settings as this store holds them, whatever stores them: the main switch, each
 * ability's default provider, the decision thresholds and the limits of a call.
 *
 * Values that need checking are returned as stored, as strings; the rules that read them decide what they mean.
 */
interface ModuleSettingsInterface
{
    /**
     * Whether any request may leave the store
     *
     * @return bool
     */
    public function isEnabled(): bool;

    /**
     * The code of the provider that serves an ability unless a feature says otherwise; empty when none is chosen
     *
     * @param Ability $ability
     * @return string
     */
    public function defaultProvider(Ability $ability): string;

    /**
     * The probability at or above which an answer is yes, as stored; empty when not set
     *
     * @return string
     */
    public function yesAt(): string;

    /**
     * The probability at or below which an answer is no, as stored; empty when not set
     *
     * @return string
     */
    public function noAt(): string;

    /**
     * After how many seconds a call gives up, as stored; empty when not set
     *
     * @return string
     */
    public function timeout(): string;

    /**
     * The most tokens an answer may use, as stored; empty when not set
     *
     * @return string
     */
    public function maxOutputTokens(): string;
}
