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
 * Records every request and answers each with the exchange the test set
 */
class HttpTransport implements HttpTransportInterface
{
    /**
     * @var list<HttpRequestInterface>
     */
    public array $sent = [];

    public function __construct(
        private HttpExchangeInterface $answer
    ) {
    }

    public function answerWith(HttpExchangeInterface $answer): void
    {
        $this->answer = $answer;
    }

    public function send(HttpRequestInterface $request): HttpExchangeInterface
    {
        $this->sent[] = $request;

        return $this->answer;
    }
}
