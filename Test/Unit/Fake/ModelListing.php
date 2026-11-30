<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpMethod;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelListingInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterface;
use Hryvinskyi\Llm\Model\Data\ModelPage;
use Hryvinskyi\Llm\Model\Transport\HttpRequest;

/**
 * A listing that asks for `/v1/models` with the credential in a bearer header and a later page's cursor in the
 * query parameter `after`, and reads the pages the test scripted, one per read(), in order; it records every
 * cursor it was asked for and every exchange it read
 */
class ModelListing implements ModelListingInterface
{
    /**
     * @var list<string>
     */
    public array $cursors = [];

    /**
     * @var list<HttpExchangeInterface>
     */
    public array $read = [];

    /**
     * @param list<ModelPageInterface> $pages
     * @param string|null $refusedCursor a cursor whose request cannot be built
     */
    public function __construct(
        private readonly array $pages = [],
        private readonly ?string $refusedCursor = null
    ) {
    }

    public function request(ConnectionInterface $connection, string $cursor): HttpRequestInterface
    {
        $this->cursors[] = $cursor;
        if ($cursor === $this->refusedCursor) {
            throw new InvalidRequestException(InvalidRequestException::REASON_PATH, 'The cursor cannot be sent.');
        }

        return new HttpRequest(
            $connection,
            HttpMethod::Get,
            '/v1/models',
            ['Authorization' => 'Bearer ' . $connection->getCredential()],
            '',
            90,
            $cursor !== '' ? ['after' => $cursor] : []
        );
    }

    public function read(HttpExchangeInterface $exchange): ModelPageInterface
    {
        $this->read[] = $exchange;

        return $this->pages[count($this->read) - 1] ?? new ModelPage([], '', false);
    }

    /**
     * A readable page
     *
     * @param array<mixed> $models
     * @param string $nextCursor
     * @return ModelPageInterface
     */
    public static function page(array $models, string $nextCursor = ''): ModelPageInterface
    {
        return new ModelPage($models, $nextCursor);
    }
}
