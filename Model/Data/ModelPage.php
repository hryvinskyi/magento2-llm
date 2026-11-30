<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterface;

/**
 * A page of a model list; built through ModelPageFactoryInterface.
 *
 * Only the string items of the ids given are kept, in their order: a body may name anything, and what is not a
 * string is no id. An unreadable page names no id and no cursor.
 */
class ModelPage implements ModelPageInterface
{
    /**
     * @var list<string>
     */
    private readonly array $models;

    /**
     * @param array<mixed> $models
     * @param string $nextCursor
     * @param bool $readable
     * @throws InvalidRequestException when an unreadable page names an id or a cursor
     */
    public function __construct(
        array $models = [],
        private readonly string $nextCursor = '',
        private readonly bool $readable = true
    ) {
        $this->models = array_values(array_filter($models, 'is_string'));
        if (!$readable && ($this->models !== [] || $nextCursor !== '')) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_EXCHANGE,
                'An unreadable model page names no model and no cursor.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getModels(): array
    {
        return $this->models;
    }

    /**
     * @inheritDoc
     */
    public function getNextCursor(): string
    {
        return $this->nextCursor;
    }

    /**
     * @inheritDoc
     */
    public function isReadable(): bool
    {
        return $this->readable;
    }
}
