<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Transport;

/**
 * Resolves a host through the operating system's resolver, the hosts file included, to its IPv4 and IPv6
 * addresses.
 *
 * An IP address resolves to itself. A name is looked up with the system's getaddrinfo, which answers both families
 * (A and AAAA records, and the hosts file's entries of either) in the order the system prefers to connect to them;
 * that order is kept and repeats are dropped. A DNS-only lookup is not used: it would skip the hosts file and
 * disagree with the rest of the machine. A host the lookup cannot take (a NUL byte in it) resolves to nothing.
 */
class SystemHostResolver implements HostResolverInterface
{
    /**
     * Where an address entry of getaddrinfo keeps the address, for IPv4 and for IPv6
     */
    private const ADDRESS_KEYS = ['sin_addr', 'sin6_addr'];

    /**
     * @inheritDoc
     */
    public function resolve(string $host): array
    {
        try {
            $literal = inet_pton($host);
            if ($literal !== false) {
                return [$literal];
            }
            $entries = socket_addrinfo_lookup($host, null, ['ai_socktype' => SOCK_STREAM]);
            $packed = [];
            foreach ($entries === false ? [] : $entries as $entry) {
                $one = $this->packedAddressOf(socket_addrinfo_explain($entry));
                if ($one !== null && !in_array($one, $packed, true)) {
                    $packed[] = $one;
                }
            }
        } catch (\ValueError) {
            return [];
        }

        return $packed;
    }

    /**
     * The packed address of one getaddrinfo entry; null when the entry holds none
     *
     * @param array<mixed> $entry
     * @return string|null
     */
    private function packedAddressOf(array $entry): ?string
    {
        $address = is_array($entry['ai_addr'] ?? null) ? $entry['ai_addr'] : [];
        foreach (self::ADDRESS_KEYS as $key) {
            $text = $address[$key] ?? null;
            $packed = is_string($text) ? inet_pton($text) : false;
            if ($packed !== false) {
                return $packed;
            }
        }

        return null;
    }
}
