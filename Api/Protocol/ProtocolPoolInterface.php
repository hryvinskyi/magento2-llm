<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * The protocol adapters other modules register, by protocol code and ability.
 *
 * A protocol implements only the abilities it has, so either lookup may find nothing: the core answers that with
 * a `not_configured` result, never with an exception.
 *
 * @api
 */
interface ProtocolPoolInterface
{
    /**
     * The decision adapter of a protocol; null when the protocol has none
     *
     * @param string $protocol
     * @return DecisionProtocolInterface|null
     */
    public function decision(string $protocol): ?DecisionProtocolInterface;

    /**
     * The writing adapter of a protocol; null when the protocol has none
     *
     * @param string $protocol
     * @return WritingProtocolInterface|null
     */
    public function writing(string $protocol): ?WritingProtocolInterface;
}
