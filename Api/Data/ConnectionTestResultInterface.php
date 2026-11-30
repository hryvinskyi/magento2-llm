<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * The answer of a connection test.
 *
 * It carries no status code, no body and no header of what the endpoint answered: a test button must not become a
 * way to read a service inside the network. A refusal comes only with `not_configured` or `credential_required`.
 * Of a model list it carries the ids only, each a model name by ProviderInterface::MODEL_PATTERN, at most
 * MAX_MODELS of them, and only when the list answered: no display name, no description, no count the provider
 * reported. The origin is where the test went or would have gone, as typed or declared, never what an endpoint
 * answered.
 *
 * @api
 */
interface ConnectionTestResultInterface
{
    /**
     * The most model ids a result carries
     */
    public const MAX_MODELS = 200;

    /**
     * Whether the provider answered with a 2xx status
     *
     * @return bool
     */
    public function isSuccessful(): bool;

    /**
     * What the test found
     *
     * @return ConnectionTestReason
     */
    public function getReason(): ConnectionTestReason;

    /**
     * Why the provider's settings refuse a connection; null unless the reason is `not_configured` or
     * `credential_required`
     *
     * @return ConnectionRefusal|null
     */
    public function getRefusal(): ?ConnectionRefusal;

    /**
     * The model ids the provider listed for the credential
     *
     * Validated and in the provider's order; empty unless the list answered with a 2xx status.
     *
     * @return list<string>
     */
    public function getModels(): array;

    /**
     * Whether the provider listed its models
     *
     * True when the provider's protocol lists models and the first page of the list answered with a 2xx status and
     * a body the protocol could read; an empty list is still listed.
     *
     * @return bool
     */
    public function isListed(): bool;

    /**
     * The origin the test went to or would have gone to
     *
     * The typed endpoint's, else the endpoint's the provider would be called at; empty when there is none.
     *
     * @return string
     */
    public function getOrigin(): string;
}
