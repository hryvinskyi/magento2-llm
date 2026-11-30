<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates endings: how what came back from a provider ends a call without an answer to use
 *
 * @api
 */
interface ExchangeEndingFactoryInterface
{
    /**
     * An ending
     *
     * @param Outcome $outcome timed_out, failed, malformed or refused
     * @param string $reason a code matching Outcome::REASON_PATTERN
     * @return ExchangeEndingInterface
     * @throws InvalidRequestException when a value breaks the rules ExchangeEndingInterface states
     */
    public function create(Outcome $outcome, string $reason): ExchangeEndingInterface;
}
