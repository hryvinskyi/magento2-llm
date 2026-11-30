<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpRequestInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpTransportInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelListingInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterface;

/**
 * Runs a protocol's model listing for a connection test.
 *
 * - At most MAX_PAGES requests, each through the transport over the test's connection and with the test's timeout.
 * - The first exchange is the test's: its status decides the test's reason. The list is listed when that exchange
 *   answered 2xx with a body the protocol could read; an empty list is still listed.
 * - An id is kept only when it is a model name (ProviderInterface::MODEL_PATTERN), once, in the provider's order,
 *   and the list stops at MAX_MODELS.
 * - A cursor is followed only when it matches CURSOR_PATTERN; any other cursor ends the list with what it has.
 * - A later page that fails (no answer, another status than 2xx, a body the protocol cannot read, a request that
 *   cannot be built for its cursor) ends the list and leaves the test's reason as the first exchange set it.
 * Nothing of a body is kept but the ids: a model name is all the admin is shown, so an endpoint typed by a
 * merchant cannot be made to show anything else through the test.
 */
class ModelLister
{
    /**
     * The most requests one listing sends
     */
    public const MAX_PAGES = 5;

    /**
     * The most model ids one listing keeps
     */
    public const MAX_MODELS = ConnectionTestResultInterface::MAX_MODELS;

    /**
     * Grammar of a cursor that is followed: a short token of letters, digits and `._:=+/-`
     */
    public const CURSOR_PATTERN = '/^[A-Za-z0-9._:=+\/-]{1,512}$/D';

    /**
     * @param HttpTransportInterface $transport
     * @param TestRequests $testRequests
     */
    public function __construct(
        private readonly HttpTransportInterface $transport,
        private readonly TestRequests $testRequests
    ) {
    }

    /**
     * List the models a connection can use
     *
     * @param ModelListingInterface $listing
     * @param ConnectionInterface $connection the connection the test was allowed to build
     * @param int $totalSeconds the test's total timeout, for each request
     * @return array{exchange: HttpExchangeInterface, listed: bool, models: list<string>} the first exchange,
     *     whether it listed, and the ids kept
     * @throws InvalidRequestException when the protocol cannot build the first page's request: a programming error
     *     of the protocol module
     */
    public function list(ModelListingInterface $listing, ConnectionInterface $connection, int $totalSeconds): array
    {
        $first = $this->send($listing->request($connection, ''), $connection, $totalSeconds);
        $page = $this->pageOf($listing, $first);
        if ($page === null) {
            return ['exchange' => $first, 'listed' => false, 'models' => []];
        }
        $models = $this->kept([], $page);
        $sent = 1;
        while ($page !== null && $sent < self::MAX_PAGES && $this->continues($page, $models)) {
            $page = $this->nextPage($listing, $connection, $page->getNextCursor(), $totalSeconds);
            $models = $page !== null ? $this->kept($models, $page) : $models;
            $sent++;
        }

        return ['exchange' => $first, 'listed' => true, 'models' => $models];
    }

    /**
     * The page after another; null when it fails
     *
     * @param ModelListingInterface $listing
     * @param ConnectionInterface $connection
     * @param string $cursor
     * @param int $totalSeconds
     * @return ModelPageInterface|null
     */
    private function nextPage(
        ModelListingInterface $listing,
        ConnectionInterface $connection,
        string $cursor,
        int $totalSeconds
    ): ?ModelPageInterface {
        try {
            $request = $listing->request($connection, $cursor);

            return $this->pageOf($listing, $this->send($request, $connection, $totalSeconds));
        } catch (InvalidRequestException) {
            return null;
        }
    }

    /**
     * Whether another page is asked for: the list is not full and the page named a cursor worth following
     *
     * @param ModelPageInterface $page
     * @param list<string> $models
     * @return bool
     */
    private function continues(ModelPageInterface $page, array $models): bool
    {
        return count($models) < self::MAX_MODELS
            && preg_match(self::CURSOR_PATTERN, $page->getNextCursor()) === 1;
    }

    /**
     * Send one page's request as the test sends it
     *
     * @param HttpRequestInterface $request
     * @param ConnectionInterface $connection
     * @param int $totalSeconds
     * @return HttpExchangeInterface
     * @throws InvalidRequestException
     */
    private function send(
        HttpRequestInterface $request,
        ConnectionInterface $connection,
        int $totalSeconds
    ): HttpExchangeInterface {
        return $this->transport->send($this->testRequests->forTest($request, $connection, $totalSeconds));
    }

    /**
     * The page an exchange holds; null unless it answered 2xx with a body the protocol could read
     *
     * @param ModelListingInterface $listing
     * @param HttpExchangeInterface $exchange
     * @return ModelPageInterface|null
     */
    private function pageOf(ModelListingInterface $listing, HttpExchangeInterface $exchange): ?ModelPageInterface
    {
        if (!$exchange->isDelivered() || intdiv($exchange->getStatus(), 100) !== 2) {
            return null;
        }
        $page = $listing->read($exchange);

        return $page->isReadable() ? $page : null;
    }

    /**
     * The ids kept so far and the page's model names after them, each once, up to MAX_MODELS
     *
     * @param list<string> $models
     * @param ModelPageInterface $page
     * @return list<string>
     */
    private function kept(array $models, ModelPageInterface $page): array
    {
        foreach ($page->getModels() as $model) {
            if (count($models) >= self::MAX_MODELS) {
                break;
            }
            if (preg_match(ProviderInterface::MODEL_PATTERN, $model) === 1 && !in_array($model, $models, true)) {
                $models[] = $model;
            }
        }

        return $models;
    }
}
