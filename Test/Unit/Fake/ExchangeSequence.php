<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;

/**
 * Records every request and answers them with the exchanges the test set, in order; the last one answers every
 * request after it
 */
class ExchangeSequence implements HttpTransportInterface
{
    /**
     * @var list<HttpRequestInterface>
     */
    public array $sent = [];

    /**
     * @param list<HttpExchangeInterface> $answers at least one
     */
    public function __construct(
        private readonly array $answers
    ) {
    }

    public function send(HttpRequestInterface $request): HttpExchangeInterface
    {
        $this->sent[] = $request;

        return $this->answers[min(count($this->sent), count($this->answers)) - 1];
    }
}
