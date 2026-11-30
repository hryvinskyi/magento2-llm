<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * How a protocol asks a provider which models a credential can use, one page at a time.
 *
 * A protocol module adds its listing to the `listings` argument of Hryvinskyi\Llm\Model\Connection\ListingPool in
 * its global `etc/di.xml`, under its protocol code. When a provider's protocol has one, the connection test is the
 * listing: it sends no model, so a provider whose model is not chosen yet can be tested.
 *
 * The core runs the pages: it sends every request through the transport with the test's timeout, over the
 * connection the test was allowed to build; calls read() only for a 2xx answer; follows a cursor only when it is a
 * short token (letters, digits and `._:=+/-`); keeps an id only when it is a model name; and stops after a few
 * pages or enough ids. A protocol without paging answers every page with no cursor; one that pages hands back the
 * provider's cursor as it is, whatever the provider calls it, and puts it into the request's query
 * (HttpRequestInterface::getQuery()) under the parameter name the provider reads.
 *
 * @api
 */
interface ModelListingInterface
{
    /**
     * The request for one page of the list
     *
     * The credential goes into a header, never into the address.
     *
     * @param ConnectionInterface $connection
     * @param string $cursor empty for the first page, else the cursor the previous page named
     * @return HttpRequestInterface
     * @throws InvalidRequestException when the request cannot be built: a programming error of the protocol module,
     *     or for a later page a cursor the request cannot carry
     */
    public function request(ConnectionInterface $connection, string $cursor): HttpRequestInterface;

    /**
     * The page an answer holds; called only for an answer with a 2xx status
     *
     * It never throws for a body it cannot read: it answers an unreadable page. It takes the ids and the cursor
     * and nothing else from the body.
     *
     * @param HttpExchangeInterface $exchange
     * @return ModelPageInterface
     */
    public function read(HttpExchangeInterface $exchange): ModelPageInterface;
}
