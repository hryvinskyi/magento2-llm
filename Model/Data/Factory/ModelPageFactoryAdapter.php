<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Protocol\ModelPageFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelPageInterfaceFactory;

/**
 * Creates model pages through the factory Magento generates for ModelPageInterface
 */
class ModelPageFactoryAdapter implements ModelPageFactoryInterface
{
    /**
     * @param ModelPageInterfaceFactory $pageFactory
     */
    public function __construct(
        private readonly ModelPageInterfaceFactory $pageFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(array $models, string $nextCursor = ''): ModelPageInterface
    {
        return $this->pageFactory->create(['models' => $models, 'nextCursor' => $nextCursor, 'readable' => true]);
    }

    /**
     * @inheritDoc
     */
    public function unreadable(): ModelPageInterface
    {
        return $this->pageFactory->create(['models' => [], 'nextCursor' => '', 'readable' => false]);
    }
}
