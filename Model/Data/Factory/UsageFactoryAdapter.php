<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterfaceFactory;

/**
 * Creates usage values through the factory Magento generates for UsageInterface
 */
class UsageFactoryAdapter implements UsageFactoryInterface
{
    /**
     * @param UsageInterfaceFactory $usageFactory
     */
    public function __construct(
        private readonly UsageInterfaceFactory $usageFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(int $inputTokens, int $outputTokens, int $requests = 1): UsageInterface
    {
        return $this->usageFactory->create([
            'inputTokens' => $inputTokens,
            'outputTokens' => $outputTokens,
            'requests' => $requests,
        ]);
    }
}
