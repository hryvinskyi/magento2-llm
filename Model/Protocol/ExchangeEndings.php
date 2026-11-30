<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Protocol;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingInterface;
use Hryvinskyi\Llm\Api\Protocol\ExchangeEndingsInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;

/**
 * How an exchange with a provider ends a call, unless it holds an answer to read.
 *
 * | what came back                                   | outcome · reason              |
 * |--------------------------------------------------|-------------------------------|
 * | the transport's `timeout`                        | timed_out · timeout           |
 * | any other transport failure                      | failed · the failure's value  |
 * | 401, 403                                         | failed · unauthorized         |
 * | 429 (the transport has already retried once)     | failed · rate_limited         |
 * | another 4xx                                      | failed · rejected             |
 * | 5xx, 3xx and any other status but 200            | failed · server_error         |
 * | 200                                              | none: the body is read        |
 * Every transport failure's value is a reason code itself (`refused_address`, `connect`, `timeout`, `too_large`,
 * `protocol`). Nothing of what the provider answered goes into an outcome or a reason.
 */
class ExchangeEndings implements ExchangeEndingsInterface
{
    /**
     * Transport failures with an outcome of their own; any other is `failed`
     */
    private const FAILURE_OUTCOMES = [
        TransportFailure::Timeout->value => Outcome::TimedOut,
    ];

    /**
     * Statuses with a reason of their own
     */
    private const STATUS_REASONS = [
        401 => ProtocolReasonInterface::UNAUTHORIZED,
        403 => ProtocolReasonInterface::UNAUTHORIZED,
        429 => ProtocolReasonInterface::RATE_LIMITED,
    ];

    /**
     * Status classes (the hundreds digit) with a reason of their own; any other is a server error
     */
    private const STATUS_CLASS_REASONS = [
        4 => ProtocolReasonInterface::REJECTED,
    ];

    /**
     * @param ExchangeEndingFactoryInterface $endings
     */
    public function __construct(
        private readonly ExchangeEndingFactoryInterface $endings
    ) {
    }

    /**
     * @inheritDoc
     */
    public function endingOf(HttpExchangeInterface $exchange): ?ExchangeEndingInterface
    {
        $failure = $exchange->getFailure();
        if ($failure !== null) {
            return $this->endings->create(self::FAILURE_OUTCOMES[$failure->value] ?? Outcome::Failed, $failure->value);
        }
        $status = $exchange->getStatus();
        if ($status === self::ANSWERED_STATUS) {
            return null;
        }

        return $this->endings->create(
            Outcome::Failed,
            self::STATUS_REASONS[$status]
                ?? self::STATUS_CLASS_REASONS[intdiv($status, 100)]
                ?? ProtocolReasonInterface::SERVER_ERROR
        );
    }
}
