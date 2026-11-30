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
 * Creates the Usage page's island; each request gets its own
 */
interface UsageIslandFactoryInterface
{
    /**
     * Create the island
     *
     * Nothing is read yet: the page host reads every part when the page is opened.
     *
     * @return IslandInterface
     */
    public function create(): IslandInterface;
}
