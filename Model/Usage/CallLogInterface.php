<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Magento\Framework\Exception\LocalizedException;

/**
 * The journal's lines for the admin, newest first, a page at a time; never their texts
 */
interface CallLogInterface
{
    public const MAX_PAGE_SIZE = 100;

    /**
     * A page of lines with an id below the one given, and this month's counts for the filter's feature
     *
     * @param CallFilter $filter
     * @param int|null $beforeCallId null for the newest lines; the previous page's next id for the page after
     * @param int $size from 1 to MAX_PAGE_SIZE
     * @return CallLogPage
     * @throws InvalidRequestException with reason `page_size` for a size outside its range
     * @throws LocalizedException when the journal cannot be reached
     */
    public function page(CallFilter $filter, ?int $beforeCallId, int $size): CallLogPage;
}
