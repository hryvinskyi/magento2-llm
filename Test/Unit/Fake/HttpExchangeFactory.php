<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Protocol\HttpExchangeFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Transport\HttpExchange;

/**
 * Builds real exchanges without the object manager
 */
class HttpExchangeFactory implements HttpExchangeFactoryInterface
{
    public function delivered(
        int $status,
        string $body,
        array $headers,
        int $attempts,
        string $detail
    ): HttpExchangeInterface {
        return new HttpExchange($status, $body, $headers, $attempts, $detail);
    }

    public function failed(TransportFailure $failure, int $attempts, string $detail): HttpExchangeInterface
    {
        return new HttpExchange(0, '', [], $attempts, $detail, $failure);
    }
}
