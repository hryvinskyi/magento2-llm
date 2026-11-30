<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\CallContextFactoryInterface;
use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\CallContextInterfaceFactory;

/**
 * Creates a call's context through the factory Magento generates for CallContextInterface
 */
class CallContextFactoryAdapter implements CallContextFactoryInterface
{
    /**
     * @param CallContextInterfaceFactory $contextFactory
     */
    public function __construct(
        private readonly CallContextInterfaceFactory $contextFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(string $subject): CallContextInterface
    {
        return $this->contextFactory->create(['subject' => $subject]);
    }
}
