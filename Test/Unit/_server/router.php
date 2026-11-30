<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

/**
 * Router of the loopback server the transport tests start with PHP's built-in web server.
 *
 * Every request is written as one JSON line to the file the LOOPBACK_LOG environment variable names: path,
 * method, Host header, header names in lower case and the size of the body. Paths:
 * - `/ok`: 200 with a small JSON body;
 * - `/redirect`: 302 to `/target`; `/target`: 200;
 * - `/slow/<seconds>`: waits, then 200;
 * - `/bytes/<n>`: 200 with a body of n bytes;
 * - `/headers/<n>`: 200 with a header whose value is n bytes long;
 * - `/sequence/<status>-<status>-…[/retry-after/<value>]`: the n-th request to this exact path answers with the
 *   n-th status, the last one repeating, each with the Retry-After header when one is asked for.
 * Anything else is a 404.
 */

$logFile = getenv('LOOPBACK_LOG');
$logFile = is_string($logFile) ? $logFile : '';
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = is_string($uri) ? (string) parse_url($uri, PHP_URL_PATH) : '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$received = getallheaders();
$headers = is_array($received) ? array_change_key_case($received) : [];

$earlier = 0;
$lines = $logFile !== '' && is_file($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES) : [];
foreach ($lines === false ? [] : $lines as $line) {
    $entry = json_decode($line, true);
    if (is_array($entry) && ($entry['path'] ?? null) === $path) {
        $earlier++;
    }
}
if ($logFile !== '') {
    file_put_contents($logFile, json_encode([
        'path' => $path,
        'method' => is_string($method) ? $method : '',
        'host' => $headers['host'] ?? '',
        'headers' => array_keys($headers),
        'bodyBytes' => strlen((string) file_get_contents('php://input')),
    ], JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND | LOCK_EX);
}

$write = static function (string $text): void {
    file_put_contents('php://output', $text);
};
$segments = explode('/', trim($path, '/')) + ['', '', '', ''];
$routes = [
    'ok' => static function () use ($write): void {
        header('Content-Type: application/json');
        $write('{"answer":"ok"}');
    },
    'redirect' => static function (): void {
        header('Location: /target', true, 302);
    },
    'target' => static function () use ($write): void {
        $write('target');
    },
    'slow' => static function (string $seconds) use ($write): void {
        sleep((int) $seconds);
        $write('slow');
    },
    'bytes' => static function (string $count) use ($write): void {
        header('Content-Type: text/plain');
        $write(str_repeat('a', (int) $count));
    },
    'headers' => static function (string $count) use ($write): void {
        header('X-Filler: ' . str_repeat('h', (int) $count));
        $write('headers');
    },
    'sequence' => static function (string $sequence, string $option, string $value) use ($earlier, $write): void {
        $statuses = explode('-', $sequence);
        $status = (int) $statuses[min($earlier, count($statuses) - 1)];
        if ($option === 'retry-after') {
            header('Retry-After: ' . $value);
        }
        http_response_code($status);
        $write('status ' . $status);
    },
];
$route = $routes[$segments[0]] ?? static function (): void {
    http_response_code(404);
};
$route($segments[1], $segments[2], $segments[3]);
