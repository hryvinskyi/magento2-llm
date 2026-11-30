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
use Hryvinskyi\Llm\Api\Protocol\ModelListingInterface;

/**
 * The model listings protocol modules add to the `listings` argument in their global `etc/di.xml`, each under its
 * protocol code.
 *
 * An item name outside the protocol-code grammar, and an item that does not implement ModelListingInterface, fail
 * when the pool is built.
 */
class ListingPool
{
    /**
     * @var array<string, ModelListingInterface>
     */
    private readonly array $listings;

    /**
     * @param array<mixed> $listings protocol code => listing
     * @throws InvalidDeclarationException
     */
    public function __construct(array $listings = [])
    {
        $valid = [];
        foreach ($listings as $protocol => $listing) {
            $code = (string) $protocol;
            if (preg_match(ProviderInterface::CODE_PATTERN, $code) !== 1) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_PROTOCOL,
                    sprintf(
                        'Listing item "%s" must be named after a protocol code matching %s.',
                        $code,
                        ProviderInterface::CODE_PATTERN
                    )
                );
            }
            if (!$listing instanceof ModelListingInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf('The listing of protocol "%s" does not implement ModelListingInterface.', $code)
                );
            }
            $valid[$code] = $listing;
        }
        $this->listings = $valid;
    }

    /**
     * The model listing of a protocol; null when the protocol has none
     *
     * @param string $protocol
     * @return ModelListingInterface|null
     */
    public function get(string $protocol): ?ModelListingInterface
    {
        return $this->listings[$protocol] ?? null;
    }
}
