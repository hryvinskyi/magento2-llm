<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

/**
 * Which IP addresses the transport may connect to, judged on packed addresses (4 bytes for IPv4, 16 for IPv6).
 *
 * The ranges are data, matched first to last; an address in none of them is public:
 * - always refused: link-local `169.254.0.0/16` and `fe80::/10` (the cloud metadata services live there), the
 *   unspecified `0.0.0.0/8` and `::`, multicast `224.0.0.0/4` and `ff00::/8`, reserved `240.0.0.0/4` (the
 *   broadcast address included), and the deprecated IPv4-compatible `::/96`;
 * - private unless the deployment allows them: `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`, the shared
 *   `100.64.0.0/10` and the unique-local `fc00::/7`;
 * - loopback, allowed: `127.0.0.0/8` and `::1`.
 * An IPv6 address that carries an IPv4 address — the IPv4-mapped `::ffff:0:0/96` and the NAT64 `64:ff9b::/96` —
 * is judged as the IPv4 address it carries, so no IPv4 rule can be stepped around by writing it as IPv6.
 * A value that is not a packed address is forbidden.
 */
class AddressRules
{
    /**
     * Range => class, matched in this order
     */
    private const RANGES = [
        '0.0.0.0/8' => AddressClass::Forbidden,
        '127.0.0.0/8' => AddressClass::Loopback,
        '169.254.0.0/16' => AddressClass::Forbidden,
        '224.0.0.0/4' => AddressClass::Forbidden,
        '240.0.0.0/4' => AddressClass::Forbidden,
        '10.0.0.0/8' => AddressClass::Private,
        '172.16.0.0/12' => AddressClass::Private,
        '192.168.0.0/16' => AddressClass::Private,
        '100.64.0.0/10' => AddressClass::Private,
        '::/128' => AddressClass::Forbidden,
        '::1/128' => AddressClass::Loopback,
        '::/96' => AddressClass::Forbidden,
        'fe80::/10' => AddressClass::Forbidden,
        'ff00::/8' => AddressClass::Forbidden,
        'fc00::/7' => AddressClass::Private,
    ];

    /**
     * IPv6 ranges whose last four bytes are an IPv4 address
     */
    private const IPV4_CARRIERS = ['::ffff:0:0/96', '64:ff9b::/96'];

    /**
     * @var list<array{network: string, prefix: int, class: AddressClass}>
     */
    private readonly array $ranges;

    /**
     * @var list<array{network: string, prefix: int}>
     */
    private readonly array $carriers;

    /**
     * Pack the ranges once
     */
    public function __construct()
    {
        $ranges = [];
        foreach (self::RANGES as $range => $class) {
            $ranges[] = $this->parsedRange($range) + ['class' => $class];
        }
        $carriers = [];
        foreach (self::IPV4_CARRIERS as $range) {
            $carriers[] = $this->parsedRange($range);
        }
        $this->ranges = $ranges;
        $this->carriers = $carriers;
    }

    /**
     * What a packed address is
     *
     * @param string $packed
     * @return AddressClass
     */
    public function classOf(string $packed): AddressClass
    {
        $length = strlen($packed);
        if ($length !== 4 && $length !== 16) {
            return AddressClass::Forbidden;
        }
        foreach ($this->carriers as $carrier) {
            if ($this->contains($carrier['network'], $carrier['prefix'], $packed)) {
                return $this->classOf(substr($packed, 12));
            }
        }
        foreach ($this->ranges as $range) {
            if ($this->contains($range['network'], $range['prefix'], $packed)) {
                return $range['class'];
            }
        }

        return AddressClass::Public;
    }

    /**
     * Whether the transport may connect to a packed address
     *
     * @param string $packed
     * @param bool $privateAllowed whether the deployment allows private addresses
     * @return bool
     */
    public function permits(string $packed, bool $privateAllowed): bool
    {
        $permitted = [
            AddressClass::Public->value => true,
            AddressClass::Loopback->value => true,
            AddressClass::Private->value => $privateAllowed,
            AddressClass::Forbidden->value => false,
        ];

        return $permitted[$this->classOf($packed)->value];
    }

    /**
     * Whether a packed address is this machine
     *
     * @param string $packed
     * @return bool
     */
    public function isLoopback(string $packed): bool
    {
        return $this->classOf($packed) === AddressClass::Loopback;
    }

    /**
     * Whether a packed network of a prefix length contains a packed address of the same family
     *
     * @param string $network
     * @param int $prefix
     * @param string $packed
     * @return bool
     */
    private function contains(string $network, int $prefix, string $packed): bool
    {
        if (strlen($network) !== strlen($packed)) {
            return false;
        }
        $bytes = intdiv($prefix, 8);
        $bits = $prefix % 8;
        if (strncmp($network, $packed, $bytes) !== 0) {
            return false;
        }
        if ($bits === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $bits)) & 0xFF;

        return (ord($network[$bytes]) & $mask) === (ord($packed[$bytes]) & $mask);
    }

    /**
     * A range written as `address/prefix`, packed
     *
     * @param string $range
     * @return array{network: string, prefix: int}
     * @throws \LogicException when a range of this class is not written as one
     */
    private function parsedRange(string $range): array
    {
        [$address, $prefix] = explode('/', $range, 2) + [1 => ''];
        $network = inet_pton($address);
        if ($network === false || !ctype_digit($prefix) || (int) $prefix > strlen($network) * 8) {
            throw new \LogicException(sprintf('Address range "%s" is not written as address/prefix.', $range));
        }

        return ['network' => $network, 'prefix' => (int) $prefix];
    }
}
