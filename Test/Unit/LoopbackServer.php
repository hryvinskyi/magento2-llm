<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Shell;
use Magento\Framework\Shell\CommandRenderer;

/**
 * PHP's built-in web server on a loopback address (127.0.0.1 unless another is given, such as ::1), on a port found
 * free, with the router under `_server/`.
 *
 * Started by the constructor through the platform's shell wrapper, stopped by stop() or when the object goes
 * away, so a test that fails still stops it. It is single-threaded: a request the router holds (`/slow`) blocks
 * the next one, so every test starts its own server. Nothing it serves leaves the machine.
 */
class LoopbackServer
{
    public const HOST = '127.0.0.1';
    public const HOST_IPV6 = '::1';

    private const START_TIMEOUT_SECONDS = 10;

    /**
     * @var Shell
     */
    private readonly Shell $shell;

    /**
     * @var string
     */
    private readonly string $host;

    /**
     * @var int
     */
    private readonly int $port;

    /**
     * @var string
     */
    private readonly string $directory;

    /**
     * The server's process id; 0 once it is stopped
     *
     * @var int
     */
    private int $pid = 0;

    /**
     * @param string $host a loopback IP address, IPv6 without brackets
     */
    public function __construct(string $host = self::HOST)
    {
        $this->shell = new Shell(new CommandRenderer());
        $this->host = $host;
        $this->port = self::freePort($host);
        $this->directory = sys_get_temp_dir() . '/llm-loopback-' . bin2hex(random_bytes(8));
        if (!mkdir($this->directory, 0700)) {
            throw new \RuntimeException('The loopback server directory could not be created.');
        }
        $pid = $this->shell->execute(
            'LOOPBACK_LOG=%s %s -S %s %s < /dev/null > %s 2>&1 & echo $!',
            [
                $this->directory . '/requests.log',
                PHP_BINARY,
                self::authority($host, $this->port),
                __DIR__ . '/_server/router.php',
                $this->directory . '/server.out',
            ]
        );
        $this->pid = (int) trim($pid);
        if ($this->pid <= 0) {
            $this->removeDirectory();
            throw new \RuntimeException('The loopback server could not be started.');
        }
        $this->awaitListening();
    }

    public function __destruct()
    {
        $this->stop();
    }

    /**
     * A TCP port on a loopback address that nothing listens on at this moment
     *
     * @param string $host
     * @return int
     */
    public static function freePort(string $host = self::HOST): int
    {
        $socket = stream_socket_server('tcp://' . self::authority($host, 0), $errorCode, $errorMessage);
        if ($socket === false) {
            throw new \RuntimeException('No free port: ' . $errorMessage);
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }

    /**
     * The port the server listens on
     *
     * @return int
     */
    public function port(): int
    {
        return $this->port;
    }

    /**
     * `http://<host>:<port>`, an IPv6 host in brackets
     *
     * @return string
     */
    public function origin(): string
    {
        return 'http://' . self::authority($this->host, $this->port);
    }

    /**
     * `host:port`, an IPv6 host in brackets
     *
     * @param string $host
     * @param int $port
     * @return string
     */
    public static function authority(string $host, int $port): string
    {
        return (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
    }

    /**
     * Every request the router saw, in order
     *
     * @return list<array{path: string, method: string, host: string, headers: list<string>, bodyBytes: int}>
     */
    public function requests(): array
    {
        $log = $this->directory . '/requests.log';
        $lines = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $requests = [];
        foreach ($lines === false ? [] : $lines as $line) {
            $entry = json_decode($line, true);
            if (!is_array($entry)) {
                continue;
            }
            $headers = is_array($entry['headers'] ?? null) ? $entry['headers'] : [];
            $requests[] = [
                'path' => is_string($entry['path'] ?? null) ? $entry['path'] : '',
                'method' => is_string($entry['method'] ?? null) ? $entry['method'] : '',
                'host' => is_string($entry['host'] ?? null) ? $entry['host'] : '',
                'headers' => array_values(array_filter($headers, 'is_string')),
                'bodyBytes' => is_int($entry['bodyBytes'] ?? null) ? $entry['bodyBytes'] : 0,
            ];
        }

        return $requests;
    }

    /**
     * Stop the server and remove what it wrote
     *
     * @return void
     */
    public function stop(): void
    {
        if ($this->pid > 0) {
            try {
                $this->shell->execute('kill %s', [(string) $this->pid]);
            } catch (LocalizedException) {
                // the server has already gone
            }
            $this->pid = 0;
        }
        $this->removeDirectory();
    }

    /**
     * Wait until the server accepts connections
     *
     * @return void
     */
    private function awaitListening(): void
    {
        $deadline = microtime(true) + self::START_TIMEOUT_SECONDS;
        set_error_handler(static fn (): bool => true);
        try {
            while (microtime(true) < $deadline) {
                $socket = stream_socket_client(
                    'tcp://' . self::authority($this->host, $this->port),
                    $errorCode,
                    $errorMessage,
                    1
                );
                if ($socket !== false) {
                    fclose($socket);

                    return;
                }
                usleep(20000);
            }
        } finally {
            restore_error_handler();
        }
        $outputFile = $this->directory . '/server.out';
        $output = is_file($outputFile) ? (string) file_get_contents($outputFile) : '';
        $this->stop();
        throw new \RuntimeException('The loopback server did not start: ' . $output);
    }

    /**
     * Remove the server's directory
     *
     * @return void
     */
    private function removeDirectory(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }
        foreach (['requests.log', 'server.out'] as $file) {
            if (is_file($this->directory . '/' . $file)) {
                unlink($this->directory . '/' . $file);
            }
        }
        rmdir($this->directory);
    }
}
