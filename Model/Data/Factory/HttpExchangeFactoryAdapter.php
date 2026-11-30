<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Protocol\HttpExchangeFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterfaceFactory;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;

/**
 * Creates exchanges through the factory Magento generates for HttpExchangeInterface.
 *
 * A delivered exchange leaves the failure out rather than passing null: the compiled object manager reads a null
 * handed to an enum-typed parameter as "not given".
 */
class HttpExchangeFactoryAdapter implements HttpExchangeFactoryInterface
{
    /**
     * @param HttpExchangeInterfaceFactory $exchangeFactory
     */
    public function __construct(
        private readonly HttpExchangeInterfaceFactory $exchangeFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function delivered(
        int $status,
        string $body,
        array $headers,
        int $attempts,
        string $detail
    ): HttpExchangeInterface {
        return $this->exchangeFactory->create([
            'status' => $status,
            'body' => $body,
            'headers' => $headers,
            'attempts' => $attempts,
            'detail' => $detail,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function failed(TransportFailure $failure, int $attempts, string $detail): HttpExchangeInterface
    {
        return $this->exchangeFactory->create([
            'status' => 0,
            'body' => '',
            'headers' => [],
            'attempts' => $attempts,
            'detail' => $detail,
            'failure' => $failure,
        ]);
    }
}
