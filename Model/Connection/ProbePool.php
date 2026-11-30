<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionProbeInterface;

/**
 * The probes protocol modules add to the `probes` argument in their global `etc/di.xml`, each under its protocol
 * code.
 *
 * An item name outside the protocol-code grammar, and an item that does not implement ConnectionProbeInterface,
 * fail when the pool is built.
 */
class ProbePool
{
    /**
     * @var array<string, ConnectionProbeInterface>
     */
    private readonly array $probes;

    /**
     * @param array<mixed> $probes protocol code => probe
     * @throws InvalidDeclarationException
     */
    public function __construct(array $probes = [])
    {
        $valid = [];
        foreach ($probes as $protocol => $probe) {
            $code = (string) $protocol;
            if (preg_match(ProviderInterface::CODE_PATTERN, $code) !== 1) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_PROTOCOL,
                    sprintf(
                        'Probe item "%s" must be named after a protocol code matching %s.',
                        $code,
                        ProviderInterface::CODE_PATTERN
                    )
                );
            }
            if (!$probe instanceof ConnectionProbeInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf('The probe of protocol "%s" does not implement ConnectionProbeInterface.', $code)
                );
            }
            $valid[$code] = $probe;
        }
        $this->probes = $valid;
    }

    /**
     * The probe of a protocol; null when the protocol has none
     *
     * @param string $protocol
     * @return ConnectionProbeInterface|null
     */
    public function get(string $protocol): ?ConnectionProbeInterface
    {
        return $this->probes[$protocol] ?? null;
    }
}
