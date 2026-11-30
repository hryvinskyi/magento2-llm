<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingInterface;

/**
 * How what came back from a provider ends a call, valid by construction; built through
 * ExchangeEndingFactoryInterface
 */
class ExchangeEnding implements ExchangeEndingInterface
{
    /**
     * The outcomes a protocol adapter may end a call with: an answered call has no ending, and off, not configured
     * and over budget are the core's to decide before anything is sent
     */
    private const ENDING_OUTCOMES = [
        Outcome::TimedOut->value => true,
        Outcome::Failed->value => true,
        Outcome::Malformed->value => true,
        Outcome::Refused->value => true,
    ];

    /**
     * @param Outcome $outcome
     * @param string $reason a code matching Outcome::REASON_PATTERN
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly Outcome $outcome,
        private readonly string $reason
    ) {
        if (!isset(self::ENDING_OUTCOMES[$outcome->value])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OUTCOME,
                sprintf(
                    'An exchange ends a call as %s; got %s.',
                    implode(', ', array_keys(self::ENDING_OUTCOMES)),
                    $outcome->value
                )
            );
        }
        if (preg_match(Outcome::REASON_PATTERN, $reason) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                sprintf('An ending carries a reason code matching %s.', Outcome::REASON_PATTERN)
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    /**
     * @inheritDoc
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
