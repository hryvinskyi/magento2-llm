<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Endpoint;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * The one grammar of an endpoint and the one rule that says where an endpoint sends a request.
 *
 * An endpoint is a base address, `https://host[:port][/path-prefix]`, or `http://` only to this machine
 * (`localhost`, `127.0.0.0/8`, `[::1]`). It carries no user information, no query and no fragment, no whitespace
 * or control character, and is at most MAX_LENGTH characters long. The scheme is written in lower case; the host
 * is a DNS name or an IP literal (IPv6 in brackets); the port, when given, is 1–65535. A trailing `/` is dropped.
 * The path and the method of a request are a protocol's: nothing here accepts either.
 *
 * The origin of an endpoint is `scheme://host[:port]` with the host in lower case (an IPv6 literal in its
 * canonical form) and the scheme's default port left out. Two endpoints are the same place exactly when their
 * origins are equal strings. The target of an endpoint is what a connection to it needs: scheme, host and port.
 *
 * No message this class produces repeats the endpoint it was given: a refused value may carry a user name and a
 * password.
 */
class EndpointRules
{
    public const MAX_LENGTH = 2048;

    /**
     * Scheme, authority and an optional path made of RFC 3986 path characters and percent-escapes
     */
    private const PATTERN = '#^(?<scheme>https?)://(?<host>[A-Za-z0-9.-]+|\[[0-9A-Fa-f:.]+\])(?::(?<port>[0-9]{1,5}))?'
        . '(?<path>(?:/(?:[A-Za-z0-9\-._~!$&\'()*+,;=:@]|%[0-9A-Fa-f]{2})*)*)$#D';

    /**
     * A DNS name: dot-separated labels of letters, digits and inner hyphens, 1–63 characters each
     */
    private const DNS_NAME_PATTERN = '/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?'
        . '(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/D';

    private const DEFAULT_PORTS = ['https' => 443, 'http' => 80];

    /**
     * Whether a value is an endpoint
     *
     * @param string $endpoint
     * @return bool
     */
    public function isValid(string $endpoint): bool
    {
        return $this->parse($endpoint) !== null;
    }

    /**
     * The endpoint as it is kept: without a trailing `/`
     *
     * @param string $endpoint
     * @return string
     * @throws InvalidRequestException when the value is not an endpoint
     */
    public function normalize(string $endpoint): string
    {
        $parts = $this->parse($endpoint) ?? $this->refuse();

        return $parts['scheme'] . '://' . $parts['host']
            . ($parts['port'] !== '' ? ':' . $parts['port'] : '')
            . rtrim($parts['path'], '/');
    }

    /**
     * Where an endpoint sends a request: `scheme://host[:port]`
     *
     * @param string $endpoint
     * @return string
     * @throws InvalidRequestException when the value is not an endpoint
     */
    public function originOf(string $endpoint): string
    {
        $parts = $this->parse($endpoint) ?? $this->refuse();
        $port = $parts['port'] === '' ? null : (int) $parts['port'];
        if ($port === self::DEFAULT_PORTS[$parts['scheme']]) {
            $port = null;
        }

        return $parts['scheme'] . '://' . $this->canonicalHost($parts['host']) . ($port !== null ? ':' . $port : '');
    }

    /**
     * Where a request to an endpoint connects: the scheme, the host and the port
     *
     * The host is in lower case, an IPv6 literal in its canonical form and without its brackets, so it can be
     * looked up or compared as it is; the port is the scheme's default when the endpoint names none.
     *
     * @param string $endpoint
     * @return array{scheme: 'http'|'https', host: string, port: int}
     * @throws InvalidRequestException when the value is not an endpoint
     */
    public function targetOf(string $endpoint): array
    {
        $parts = $this->parse($endpoint) ?? $this->refuse();
        $host = $this->canonicalHost($parts['host']);
        if (str_starts_with($host, '[')) {
            $host = substr($host, 1, -1);
        }

        return [
            'scheme' => $parts['scheme'],
            'host' => $host,
            'port' => $parts['port'] === '' ? self::DEFAULT_PORTS[$parts['scheme']] : (int) $parts['port'],
        ];
    }

    /**
     * The parts of an endpoint, or null when the value is not one
     *
     * @param string $endpoint
     * @return array{scheme: 'http'|'https', host: string, port: string, path: string}|null
     */
    private function parse(string $endpoint): ?array
    {
        if (strlen($endpoint) > self::MAX_LENGTH
            || preg_match('/[\x00-\x20\x7F]/', $endpoint) === 1
            || preg_match(self::PATTERN, $endpoint, $matches) !== 1
        ) {
            return null;
        }
        $scheme = $matches['scheme'] === 'http' ? 'http' : 'https';
        $host = $matches['host'];
        $port = $matches['port'];
        if (!$this->isHost($host) || !$this->isPort($port)) {
            return null;
        }
        if ($scheme === 'http' && !$this->isThisMachine($host)) {
            return null;
        }

        return ['scheme' => $scheme, 'host' => $host, 'port' => $port, 'path' => $matches['path']];
    }

    /**
     * Whether the authority's host is a DNS name or an IP literal
     *
     * @param string $host
     * @return bool
     */
    private function isHost(string $host): bool
    {
        if (str_starts_with($host, '[')) {
            return filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
        }

        return preg_match(self::DNS_NAME_PATTERN, $host) === 1;
    }

    /**
     * Whether a port is absent or 1–65535
     *
     * @param string $port
     * @return bool
     */
    private function isPort(string $port): bool
    {
        return $port === '' || ((int) $port >= 1 && (int) $port <= 65535);
    }

    /**
     * Whether a host is this machine: `localhost`, an address in 127.0.0.0/8, or `[::1]`
     *
     * @param string $host
     * @return bool
     */
    private function isThisMachine(string $host): bool
    {
        if (strtolower($host) === 'localhost') {
            return true;
        }
        if (str_starts_with($host, '[')) {
            return $this->canonicalHost($host) === '[::1]';
        }

        return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false && str_starts_with($host, '127.');
    }

    /**
     * The host in lower case; an IPv6 literal in its canonical form
     *
     * @param string $host
     * @return string
     */
    private function canonicalHost(string $host): string
    {
        if (!str_starts_with($host, '[')) {
            return strtolower($host);
        }
        $packed = inet_pton(substr($host, 1, -1));
        $canonical = $packed === false ? false : inet_ntop($packed);

        return '[' . strtolower($canonical === false ? substr($host, 1, -1) : $canonical) . ']';
    }

    /**
     * Refuse a value that is not an endpoint, without repeating it
     *
     * @return never
     * @throws InvalidRequestException
     */
    private function refuse(): never
    {
        throw new InvalidRequestException(
            InvalidRequestException::REASON_ENDPOINT,
            'An endpoint is https://host[:port][/path], or http:// to this machine only, without user information,'
            . ' query or fragment, at most ' . self::MAX_LENGTH . ' characters.'
        );
    }
}
