<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;

/**
 * Asks for one model turn on behalf of a registered conversation feature.
 *
 * Configuration, limits, and exchange failures are reported through the outcome and reason code.
 * A conversation returns tool calls to the caller, which decides whether and how to execute them.
 *
 * @api
 */
interface ConversationInterface
{
    /**
     * Send the transcript on behalf of the feature.
     *
     * @param string $featureKey
     * @param ConversationRequestInterface $request
     * @param CallContextInterface|null $context
     * @return ConversationResultInterface
     * @throws ForbiddenAreaException before feature lookup in the storefront or web API areas
     * @throws UnknownFeatureException when the feature key is unknown
     * @throws InvalidRequestException with reason `ability` when the feature has another ability
     */
    public function converse(
        string $featureKey,
        ConversationRequestInterface $request,
        ?CallContextInterface $context = null
    ): ConversationResultInterface;
}
