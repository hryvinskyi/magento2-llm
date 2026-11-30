<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * One journal line with what was sent and what came back, for the admin's request drawer
 */
interface CallDetailInterface
{
    /**
     * The line and its texts
     *
     * @param int $callId
     * @return CallDetail
     * @throws NoSuchEntityException when the journal has no line with the id
     * @throws LocalizedException when the journal cannot be reached
     */
    public function get(int $callId): CallDetail;
}
