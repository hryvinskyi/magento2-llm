<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Protocol;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;

/**
 * The protocol adapters protocol modules add to the `decisionProtocols` and `writingProtocols` arguments in their
 * global `etc/di.xml`, each under its protocol code.
 *
 * An item name outside the protocol-code grammar, and an item that does not implement the ability's interface,
 * fail when the pool is built.
 */
class ProtocolPool implements ProtocolPoolInterface
{
    /**
     * @var array<string, DecisionProtocolInterface>
     */
    private readonly array $decisionProtocols;

    /**
     * @var array<string, WritingProtocolInterface>
     */
    private readonly array $writingProtocols;

    /**
     * @param array<mixed> $decisionProtocols protocol code => decision adapter
     * @param array<mixed> $writingProtocols protocol code => writing adapter
     * @throws InvalidDeclarationException
     */
    public function __construct(array $decisionProtocols = [], array $writingProtocols = [])
    {
        $decision = [];
        foreach ($decisionProtocols as $protocol => $adapter) {
            $protocol = $this->protocolCode($protocol);
            if (!$adapter instanceof DecisionProtocolInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf(
                        'The decision adapter of protocol "%s" does not implement DecisionProtocolInterface.',
                        $protocol
                    )
                );
            }
            $decision[$protocol] = $adapter;
        }
        $writing = [];
        foreach ($writingProtocols as $protocol => $adapter) {
            $protocol = $this->protocolCode($protocol);
            if (!$adapter instanceof WritingProtocolInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf(
                        'The writing adapter of protocol "%s" does not implement WritingProtocolInterface.',
                        $protocol
                    )
                );
            }
            $writing[$protocol] = $adapter;
        }
        $this->decisionProtocols = $decision;
        $this->writingProtocols = $writing;
    }

    /**
     * @inheritDoc
     */
    public function decision(string $protocol): ?DecisionProtocolInterface
    {
        return $this->decisionProtocols[$protocol] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function writing(string $protocol): ?WritingProtocolInterface
    {
        return $this->writingProtocols[$protocol] ?? null;
    }

    /**
     * An item name, checked against the protocol-code grammar
     *
     * @param int|string $name
     * @return string
     * @throws InvalidDeclarationException
     */
    private function protocolCode(int|string $name): string
    {
        $code = (string) $name;
        if (preg_match(ProviderInterface::CODE_PATTERN, $code) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_PROTOCOL,
                sprintf(
                    'Protocol adapter item "%s" must be named after a protocol code matching %s.',
                    $code,
                    ProviderInterface::CODE_PATTERN
                )
            );
        }

        return $code;
    }
}
