<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Cron;

use Hryvinskyi\Llm\Model\Journal\Purger;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

/**
 * Daily job: keeps the AI call journal, the daily counts and the monthly budget's money within their retention
 */
class PurgeCalls
{
    /**
     * @param Purger $purger
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Purger $purger,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Cron entry point
     *
     * @return void
     * @throws LocalizedException when a table cannot be reached
     */
    public function execute(): void
    {
        $touched = $this->purger->purge();
        if (array_sum($touched) > 0) {
            $this->logger->info(sprintf(
                'AI call journal retention: %d texts emptied, %d lines, %d daily counts, %d expired money '
                . 'reservations, %d months of spend and %d rows of daily usage deleted.',
                $touched['texts'],
                $touched['calls'],
                $touched['budget'],
                $touched['reservations'],
                $touched['spend'],
                $touched['usage_days']
            ));
        }
    }
}
