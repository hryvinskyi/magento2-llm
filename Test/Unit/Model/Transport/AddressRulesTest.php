<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Model\Transport\AddressClass;
use Hryvinskyi\Llm\Model\Transport\AddressRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which addresses the transport may connect to: allowed, refused, or refused unless the deployment allows
 * private addresses
 */
class AddressRulesTest extends TestCase
{
    private const ALLOWED = 'allowed';
    private const REFUSED = 'refused';
    private const PRIVATE = 'refused unless allowed';

    #[DataProvider('addresses')]
    public function testEachAddressGetsItsVerdict(string $address, string $verdict, AddressClass $class): void
    {
        $rules = new AddressRules();
        $packed = (string) inet_pton($address);

        self::assertSame($class, $rules->classOf($packed));
        self::assertSame($verdict === self::ALLOWED, $rules->permits($packed, false), 'Private addresses off');
        self::assertSame($verdict !== self::REFUSED, $rules->permits($packed, true), 'Private addresses on');
        self::assertSame($class === AddressClass::Loopback, $rules->isLoopback($packed));
    }

    /**
     * @param string $value
     */
    #[DataProvider('notPacked')]
    public function testAValueThatIsNotAPackedAddressIsRefused(string $value): void
    {
        $rules = new AddressRules();

        self::assertSame(AddressClass::Forbidden, $rules->classOf($value));
        self::assertFalse($rules->permits($value, true));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: AddressClass}>
     */
    public static function addresses(): array
    {
        return [
            'public IPv4' => ['93.184.216.34', self::ALLOWED, AddressClass::Public],
            'public IPv4 next to a private range' => ['172.32.0.1', self::ALLOWED, AddressClass::Public],
            'public IPv4 next to the shared range' => ['100.128.0.1', self::ALLOWED, AddressClass::Public],
            'public IPv6' => ['2606:2800:220:1:248:1893:25c8:1946', self::ALLOWED, AddressClass::Public],
            'loopback' => ['127.0.0.1', self::ALLOWED, AddressClass::Loopback],
            'loopback, anywhere in 127/8' => ['127.255.0.9', self::ALLOWED, AddressClass::Loopback],
            'IPv6 loopback' => ['::1', self::ALLOWED, AddressClass::Loopback],
            'IPv4-mapped loopback' => ['::ffff:127.0.0.1', self::ALLOWED, AddressClass::Loopback],
            'the cloud metadata address' => ['169.254.169.254', self::REFUSED, AddressClass::Forbidden],
            'IPv4-mapped metadata address' => ['::ffff:169.254.169.254', self::REFUSED, AddressClass::Forbidden],
            'NAT64 metadata address' => ['64:ff9b::a9fe:a9fe', self::REFUSED, AddressClass::Forbidden],
            'IPv6 link-local' => ['fe80::1', self::REFUSED, AddressClass::Forbidden],
            'IPv6 link-local, end of the range' => ['febf::1', self::REFUSED, AddressClass::Forbidden],
            'unspecified IPv4' => ['0.0.0.0', self::REFUSED, AddressClass::Forbidden],
            'this network' => ['0.1.2.3', self::REFUSED, AddressClass::Forbidden],
            'unspecified IPv6' => ['::', self::REFUSED, AddressClass::Forbidden],
            'IPv4-compatible IPv6' => ['::10.0.0.5', self::REFUSED, AddressClass::Forbidden],
            'multicast IPv4' => ['224.0.0.251', self::REFUSED, AddressClass::Forbidden],
            'multicast IPv6' => ['ff02::1', self::REFUSED, AddressClass::Forbidden],
            'broadcast' => ['255.255.255.255', self::REFUSED, AddressClass::Forbidden],
            'reserved' => ['240.0.0.1', self::REFUSED, AddressClass::Forbidden],
            '10/8' => ['10.0.0.5', self::PRIVATE, AddressClass::Private],
            '172.16/12, start' => ['172.16.0.1', self::PRIVATE, AddressClass::Private],
            '172.16/12, end' => ['172.31.255.254', self::PRIVATE, AddressClass::Private],
            '192.168/16' => ['192.168.1.10', self::PRIVATE, AddressClass::Private],
            '100.64/10' => ['100.64.0.1', self::PRIVATE, AddressClass::Private],
            'unique local IPv6' => ['fd12:3456:789a::1', self::PRIVATE, AddressClass::Private],
            'unique local IPv6, fc half' => ['fc00::1', self::PRIVATE, AddressClass::Private],
            'IPv4-mapped private' => ['::ffff:10.0.0.5', self::PRIVATE, AddressClass::Private],
            'IPv4-mapped private, 192.168' => ['::ffff:192.168.0.1', self::PRIVATE, AddressClass::Private],
            'IPv4-mapped public' => ['::ffff:93.184.216.34', self::ALLOWED, AddressClass::Public],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function notPacked(): array
    {
        return [
            'empty' => [''],
            'an address as text' => ['10.0.0.5'],
            'five bytes' => ["\x7f\x00\x00\x01\x00"],
        ];
    }
}
