<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * A service that answers: what it is called, which wire protocol it speaks and what it needs.
 *
 * Providers are `di.xml` data collected by the provider registry; a new provider on an existing protocol needs no
 * PHP. Valid by construction:
 * - the code and the protocol match CODE_PATTERN (the code becomes part of the configuration path
 *   `hryvinskyi_llm/provider_<code>/…`);
 * - the label is not blank;
 * - there is at least one ability, none twice;
 * - the default endpoint is empty or a base address, `https://host[:port][/path]` or `http://` to this machine
 *   (`localhost`, `127.0.0.0/8`, `[::1]`), without user information, query or fragment, kept without a trailing
 *   `/`; a provider that does not ask the merchant for an endpoint declares one;
 * - the default model is empty or matches MODEL_PATTERN.
 *
 * @api
 */
interface ProviderInterface
{
    /**
     * Grammar of a provider code and of a protocol code: a lower-case letter, then up to 31 lower-case letters,
     * digits or underscores
     */
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{0,31}$/D';

    /**
     * Grammar of a model name: 1–128 letters, digits, `.`, `_`, `:`, `/` or `-`. A model name may come from what a
     * provider echoed and is printed in the admin, so nothing else is accepted.
     */
    public const MODEL_PATTERN = '/^[A-Za-z0-9._:\/-]{1,128}$/D';

    /**
     * The provider's code
     *
     * @return string
     */
    public function getCode(): string;

    /**
     * The provider's name as declared: a source phrase, translated by the admin layer that prints it
     *
     * @return string
     */
    public function getLabel(): string;

    /**
     * The code of the wire protocol the provider speaks
     *
     * @return string
     */
    public function getProtocol(): string;

    /**
     * What the provider can do itself
     *
     * @return list<Ability>
     */
    public function getAbilities(): array;

    /**
     * The endpoint used until the merchant sets another; empty when the merchant must set one
     *
     * @return string
     */
    public function getDefaultEndpoint(): string;

    /**
     * The model used until the merchant sets another; empty when the merchant must set one
     *
     * @return string
     */
    public function getDefaultModel(): string;

    /**
     * Whether a call needs a credential
     *
     * @return bool
     */
    public function requiresCredential(): bool;

    /**
     * Whether the merchant must set the endpoint
     *
     * @return bool
     */
    public function requiresEndpoint(): bool;
}
