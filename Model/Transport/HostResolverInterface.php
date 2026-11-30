<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

/**
 * Looks a host up, once per request: the transport checks the addresses it gets and connects to one of them, so
 * no second lookup can move the request elsewhere.
 */
interface HostResolverInterface
{
    /**
     * The packed addresses a host resolves to; empty when the lookup fails
     *
     * Packed is 4 bytes for IPv4 and 16 for IPv6, in the order to try them. An IP address resolves to itself.
     *
     * @param string $host a DNS name, or an IP address (IPv6 without brackets)
     * @return list<string>
     */
    public function resolve(string $host): array;
}
