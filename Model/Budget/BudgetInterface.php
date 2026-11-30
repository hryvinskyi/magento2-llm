<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Budget;

use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Each feature's daily limit: a number of attempts per feature and UTC day, spent before a request leaves.
 *
 * The day is the UTC date of the module's clock; a new day starts a new count and nothing is ever reset. A caller
 * must not hold a database transaction open across reserve() or add(): an attempt that was sent stays spent, and a
 * count written inside a transaction that rolls back would be lost with it.
 *
 * Consumers never see this port: what they learn is "over budget", through FeatureAvailabilityInterface.
 */
interface BudgetInterface
{
    /**
     * Take one attempt of today's limit; false when none is left
     *
     * A limit of 0 means no limit: always true, and the attempt is still counted. Two processes can never both take
     * the last attempt: the check and the count are one conditional statement in the database.
     *
     * An attempt may be counted twice, never lost: when the connection drops during the statement and no
     * transaction is open, the database adapter reconnects and runs the statement again, and the first run may
     * already have counted. A limit errs on the safe side that way: it can refuse one call early, never let one
     * more through.
     *
     * @param string $featureKey
     * @param int $dailyLimit 0 or more
     * @return bool
     * @throws InvalidRequestException when the limit is negative
     * @throws LocalizedException when the count cannot be reached
     */
    public function reserve(string $featureKey, int $dailyLimit): bool;

    /**
     * Count attempts a call made beyond the one it reserved (a retry, a split request). Never refuses
     *
     * A count of 0 or less counts nothing.
     *
     * @param string $featureKey
     * @param int $attempts
     * @return void
     * @throws LocalizedException when the count cannot be reached
     */
    public function add(string $featureKey, int $attempts): void;

    /**
     * Attempts counted for the feature today
     *
     * @param string $featureKey
     * @return int
     * @throws LocalizedException when the count cannot be reached
     */
    public function usedToday(string $featureKey): int;
}
