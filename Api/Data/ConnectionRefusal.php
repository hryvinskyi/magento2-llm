<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Why no connection to a provider is built.
 *
 * A stored credential goes only to the endpoint it was saved for, so two of these reasons are about that rule:
 * - `unknown_provider`: no provider is declared under the code (its module was removed or disabled);
 * - `invalid_endpoint`: the endpoint setting is not an endpoint;
 * - `no_endpoint`: there is no endpoint setting and the provider declares no default;
 * - `no_model`: there is no model for the call, in the feature, in the provider's settings or in its declaration;
 * - `invalid_model`: the model for the call is not a model name;
 * - `model_holds_credential`: the model for the call contains the credential (a key typed into the model field):
 *   the provider is not used, so the key never becomes a model name in a request, a result or a journal line;
 * - `no_credential`: the provider requires a credential and none is stored;
 * - `origin_mismatch`: the credential was saved for another origin than the endpoint's;
 * - `unbound_credential`: the credential arrived without the origin it belongs to, and the endpoint is not the
 *   provider's declared default;
 * - `credential_refused`: the provider refused the stored credential on a call. Every other check passed; the
 *   provider is not called until a credential is saved for it, a connection test with the stored credential
 *   passes, or another call to it is answered. A connection test is never refused for this reason.
 *
 * @api
 */
enum ConnectionRefusal: string
{
    case UnknownProvider = 'unknown_provider';
    case InvalidEndpoint = 'invalid_endpoint';
    case NoEndpoint = 'no_endpoint';
    case NoModel = 'no_model';
    case InvalidModel = 'invalid_model';
    case ModelHoldsCredential = 'model_holds_credential';
    case NoCredential = 'no_credential';
    case OriginMismatch = 'origin_mismatch';
    case UnboundCredential = 'unbound_credential';
    case CredentialRefused = 'credential_refused';
}
