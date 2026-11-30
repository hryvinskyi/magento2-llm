<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Tests whether a provider answers, for a settings screen's button.
 *
 * - With neither an endpoint nor a credential: the provider as stored; when its settings refuse a connection the
 *   answer is `not_configured` with the refusal.
 * - A stored credential goes only where it is bound. With a typed endpoint and no typed credential, the stored
 *   credential is used only when the connection rule allows it for that endpoint (its origin is the one the
 *   credential was saved for, or the credential is unbound and the endpoint is the provider's declared default);
 *   otherwise the answer is `credential_required` and nothing is sent.
 * - A typed credential is sent to the typed endpoint, or to the stored one when none is typed.
 * - Nothing typed is stored, and a test spends no feature's daily limit and writes no journal line.
 *
 * What is sent is the protocol's model listing when it has one, and then no model is needed: the answer carries
 * the model ids the credential can use. A protocol without a listing is tested with its own probe, which names
 * the provider's model. Either way the answer never carries what the endpoint answered beyond those ids.
 *
 * @api
 */
interface ConnectionTesterInterface
{
    /**
     * Test a provider
     *
     * @param string $providerCode
     * @param string $endpoint an endpoint typed and not saved; empty for the stored one
     * @param string $credential a credential typed and not saved; empty for the stored one
     * @return ConnectionTestResultInterface
     * @throws InvalidRequestException when the protocol's probe builds an invalid request: a programming error of
     *     the protocol module
     */
    public function test(
        string $providerCode,
        string $endpoint = '',
        #[\SensitiveParameter] string $credential = ''
    ): ConnectionTestResultInterface;
}
