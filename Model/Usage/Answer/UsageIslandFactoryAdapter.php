<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminUi\Api\Page\IslandInterface;

/**
 * Creates the Usage page's island through the factory Magento generates for UsageIsland
 */
class UsageIslandFactoryAdapter implements UsageIslandFactoryInterface
{
    /**
     * @param UsageIslandFactory $islandFactory
     */
    public function __construct(
        private readonly UsageIslandFactory $islandFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(): IslandInterface
    {
        return $this->islandFactory->create();
    }
}
