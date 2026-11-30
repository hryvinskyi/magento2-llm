<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Where journal lines are written
 */
interface CallStoreInterface
{
    /**
     * Write one line, exactly as the record holds it
     *
     * @param CallRecordInterface $call
     * @param string $createdAt UTC date and time, `YYYY-MM-DD HH:MM:SS`
     * @return void
     * @throws LocalizedException when the table cannot be reached
     */
    public function append(CallRecordInterface $call, string $createdAt): void;
}
