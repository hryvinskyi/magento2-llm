<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Transport\HostResolverInterface;

/**
 * Answers each host with the addresses the test set, and counts the lookups
 */
class HostResolver implements HostResolverInterface
{
    /**
     * @var array<string, list<string>>
     */
    private array $answers = [];

    /**
     * @var list<string>
     */
    public array $lookups = [];

    /**
     * Answer a host with addresses written as text; a host not set resolves to nothing
     *
     * @param string $host
     * @param string ...$addresses
     * @return $this
     */
    public function answer(string $host, string ...$addresses): self
    {
        $this->answers[$host] = array_values(array_map(
            static fn (string $address): string => (string) inet_pton($address),
            $addresses
        ));

        return $this;
    }

    public function resolve(string $host): array
    {
        $this->lookups[] = $host;

        return $this->answers[$host] ?? [];
    }
}
