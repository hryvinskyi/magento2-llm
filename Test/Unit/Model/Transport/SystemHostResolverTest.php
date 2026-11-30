<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Model\Transport\SystemHostResolver;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * IP addresses resolve to themselves; a name goes through the system resolver, both families. Only names the hosts
 * file answers are looked up here, so nothing reaches the network.
 */
#[RequiresPhpExtension('sockets')]
class SystemHostResolverTest extends TestCase
{
    public function testAnIpv4AddressResolvesToItself(): void
    {
        self::assertSame([(string) inet_pton('10.0.0.5')], (new SystemHostResolver())->resolve('10.0.0.5'));
    }

    public function testAnIpv6AddressResolvesToItself(): void
    {
        self::assertSame([(string) inet_pton('::1')], (new SystemHostResolver())->resolve('::1'));
    }

    public function testAnIpv4MappedAddressResolvesToItself(): void
    {
        self::assertSame(
            [(string) inet_pton('::ffff:10.0.0.5')],
            (new SystemHostResolver())->resolve('::ffff:10.0.0.5')
        );
    }

    public function testAHostTheLookupCannotTakeResolvesToNothing(): void
    {
        self::assertSame([], (new SystemHostResolver())->resolve("local\0host"));
    }

    public function testLocalhostResolvesThroughTheHostsFileToBothFamiliesWithoutRepeats(): void
    {
        $addresses = (new SystemHostResolver())->resolve('localhost');

        self::assertContains((string) inet_pton('127.0.0.1'), $addresses);
        self::assertContains((string) inet_pton('::1'), $addresses, 'The IPv6 entry of the hosts file is missing.');
        self::assertSame($addresses, array_values(array_unique($addresses)));
        foreach ($addresses as $address) {
            self::assertContains(strlen($address), [4, 16], 'Every address is packed.');
        }
    }
}
