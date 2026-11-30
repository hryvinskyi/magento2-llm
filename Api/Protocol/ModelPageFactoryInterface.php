<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * Creates the pages a model listing reads
 *
 * @api
 */
interface ModelPageFactoryInterface
{
    /**
     * A page the protocol could read
     *
     * Only the string items of the list are kept, in their order.
     *
     * @param array<mixed> $models the ids the page named, as the body gave them
     * @param string $nextCursor the cursor of the next page; empty when there is none
     * @return ModelPageInterface
     */
    public function create(array $models, string $nextCursor = ''): ModelPageInterface;

    /**
     * A page whose body was not the document the protocol reads
     *
     * @return ModelPageInterface
     */
    public function unreadable(): ModelPageInterface;
}
