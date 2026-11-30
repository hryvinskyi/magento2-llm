<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ModelInfoFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Data\ModelInfoInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;

/**
 * Creates catalogue entries through the factory Magento generates for ModelInfoInterface.
 *
 * An entry without a price leaves it out rather than passing null, so the price's own default applies.
 */
class ModelInfoFactoryAdapter implements ModelInfoFactoryInterface
{
    /**
     * @param ModelInfoInterfaceFactory $infoFactory
     */
    public function __construct(
        private readonly ModelInfoInterfaceFactory $infoFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $id,
        array $aliases = [],
        string $description = '',
        int $contextTokens = 0,
        bool $recommended = false,
        ?ModelPriceInterface $price = null
    ): ModelInfoInterface {
        $arguments = [
            'id' => $id,
            'aliases' => $aliases,
            'description' => $description,
            'contextTokens' => $contextTokens,
            'recommended' => $recommended,
        ];
        if ($price !== null) {
            $arguments['price'] = $price;
        }

        return $this->infoFactory->create($arguments);
    }
}
