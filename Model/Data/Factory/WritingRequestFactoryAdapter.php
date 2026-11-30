<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterfaceFactory;

/**
 * Creates writing requests through the factory Magento generates for WritingRequestInterface.
 *
 * The schema rules the request checks its schema with come from the container; a request without a schema leaves
 * the schema out, so it takes its declared default.
 */
class WritingRequestFactoryAdapter implements WritingRequestFactoryInterface
{
    /**
     * @param WritingRequestInterfaceFactory $requestFactory
     */
    public function __construct(
        private readonly WritingRequestInterfaceFactory $requestFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $instructions,
        string $input,
        ?array $schema = null,
        int $maxOutputTokens = WritingRequestInterface::DEFAULT_MAX_OUTPUT_TOKENS
    ): WritingRequestInterface {
        $arguments = [
            'instructions' => $instructions,
            'input' => $input,
            'maxOutputTokens' => $maxOutputTokens,
        ];
        if ($schema !== null) {
            $arguments['schema'] = $schema;
        }

        return $this->requestFactory->create($arguments);
    }
}
