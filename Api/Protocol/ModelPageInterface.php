<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Protocol;

/**
 * One page of a provider's model list, as a protocol read it from an answer; built through
 * ModelPageFactoryInterface.
 *
 * It holds the ids the page named, as strings and in the provider's order, and nothing else of the body: no display
 * name, no description, no count. The ids are not validated here: the core keeps only those that are model names
 * (Hryvinskyi\Llm\Api\Data\ProviderInterface::MODEL_PATTERN). An unreadable page names no id and no cursor.
 *
 * @api
 */
interface ModelPageInterface
{
    /**
     * The ids the page named, in its order, not yet validated
     *
     * @return list<string>
     */
    public function getModels(): array;

    /**
     * The cursor that asks for the next page; empty when there is none
     *
     * @return string
     */
    public function getNextCursor(): string;

    /**
     * Whether the body was the document the protocol reads
     *
     * @return bool
     */
    public function isReadable(): bool;
}
