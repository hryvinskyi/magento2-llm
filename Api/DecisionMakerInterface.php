<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;

/**
 * Asks a language model typed questions about a text, on behalf of one registered decision feature.
 *
 * Every expected refusal is an outcome of the result, never an exception: a feature that is off, unconfigured or over
 * its daily limit or the month's money budget; a stored provider the registry no longer holds and a protocol without an
 * adapter for the ability (both `not_configured`: a module was removed, the store keeps running); a timeout, a failure
 * and a malformed answer. Nothing a protocol adapter throws reaches the caller: it becomes `failed`.
 *
 * A result that is not answered may name why (`getReason()`): the code the protocol adapter named or the core
 * decided, the same code the call's journal line carries; show a person wording of your own keyed by that code,
 * never the code's text or anything from the wire. The results that send nothing name what stopped them
 * (CoreReasonInterface): `off` names `module_off` or `feature_off`; `not_configured` names `credential_refused`
 * when the provider refused the stored key on an earlier call, and no reason otherwise; `over_budget` names
 * `daily_limit` or `monthly_budget`: the feature's daily limit or the month's money budget refused the call.
 * FeatureStateReaderInterface tells the same before a call is made.
 *
 * A provider with a decision protocol answers itself. A provider that only writes answers too: its model is asked
 * for the probabilities as JSON, and the result says so (`isEstimated()`).
 *
 * Three things are a programming error and throw, and nothing else does: a call made in a storefront or web API
 * request (the storefront, REST, SOAP or GraphQL area), checked before anything else; an unknown feature key; and a
 * feature registered for another ability. Ask from the admin, a cron job or a console command, and outside any
 * emulation of the storefront area: a call made while an admin or cron run emulates the storefront is refused too.
 *
 * What the call is about may be said with a context (CallContextFactoryInterface): its subject is the label the
 * call's journal line shows. Who asked is never part of it: the core reads that itself — an admin user, a cron run
 * or a console command. The journal keeps what was sent: send no personal data a feature does not need.
 *
 * @api
 */
interface DecisionMakerInterface
{
    /**
     * Ask the questions of the request for one feature
     *
     * @param string $featureKey
     * @param DecisionRequestInterface $request
     * @param CallContextInterface|null $context what the call is about; null when the caller does not say
     * @return DecisionResultInterface
     * @throws ForbiddenAreaException when called in the storefront, REST, SOAP or GraphQL area
     * @throws UnknownFeatureException when no feature is registered under the key
     * @throws InvalidRequestException with reason `ability` when the feature is not a decision feature
     */
    public function decide(
        string $featureKey,
        DecisionRequestInterface $request,
        ?CallContextInterface $context = null
    ): DecisionResultInterface;
}
