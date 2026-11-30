<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * A named use of a language model that another module registers.
 *
 * Valid by construction: the key matches KEY_PATTERN; the label, the module name and the disclosure are not
 * blank; the daily limit is 0 or more.
 *
 * The label and the disclosure are source phrases: returned exactly as declared, never translated here. The
 * admin layer that prints them translates them in the locale of the person reading; the declaring module puts
 * both phrases into its own `i18n/en_US.csv`.
 *
 * @api
 */
interface FeatureInterface
{
    /**
     * Grammar of a feature key: the grammar of a question id
     */
    public const KEY_PATTERN = QuestionInterface::ID_PATTERN;

    /**
     * Attempts a day a feature gets until the merchant sets another, unless its declaration says otherwise
     */
    public const DEFAULT_DAILY_LIMIT = 200;

    /**
     * The feature's key
     *
     * @return string
     */
    public function getKey(): string;

    /**
     * The feature's name, as declared (a source phrase)
     *
     * @return string
     */
    public function getLabel(): string;

    /**
     * The one ability the feature asks for
     *
     * @return Ability
     */
    public function getAbility(): Ability;

    /**
     * The module that registered the feature, e.g. `Vendor_Module`
     *
     * @return string
     */
    public function getModuleName(): string;

    /**
     * One sentence saying what leaves the store when the feature runs, as declared (a source phrase)
     *
     * @return string
     */
    public function getDisclosure(): string;

    /**
     * Attempts a day until the merchant sets another limit; 0 means no limit
     *
     * @return int
     */
    public function getDefaultDailyLimit(): int;
}
