<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Model\Money\BudgetNotices;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Notification\MessageInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * The budget notices reach the admin inbox through the platform's notifier, once a month each.
 *
 * The month used is long past, so no real notice is claimed; every row is rolled back with the test's transaction.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class BudgetNoticesInboxTest extends TestCase
{
    use DeclaresTestProviders;

    private const MONTH = '2001-03';

    public function testTheEightyPercentNoticeArrivesInTheInboxOnce(): void
    {
        $notices = $this->service(BudgetNotices::class);
        $notices->afterSpend(self::MONTH, 800, 1000, AtLimitPolicy::Pause, true);
        $notices->afterSpend(self::MONTH, 850, 1000, AtLimitPolicy::Pause, true);

        self::assertSame(
            1,
            $this->inboxRows("80% of this month's AI budget is used", 'The budget starts again on 2001-04-01 (UTC).')
        );
    }

    public function testThePausedNoticeArrivesInTheInboxOnceAsAMajorMessage(): void
    {
        $notices = $this->service(BudgetNotices::class);
        $notices->afterSpend(self::MONTH, 1000, 1000, AtLimitPolicy::Pause, true);
        $notices->budgetUsedUp(self::MONTH, AtLimitPolicy::Pause);

        self::assertSame(
            1,
            $this->inboxRows("This month's AI budget is used up", 'AI features are paused until 2001-04-01 (UTC).')
        );
    }

    /**
     * How many major inbox messages have a title and a description
     *
     * @param string $title
     * @param string $description
     * @return int
     */
    private function inboxRows(string $title, string $description): int
    {
        $resource = $this->service(ResourceConnection::class);
        $connection = $resource->getConnection();
        $count = $connection->fetchOne(
            $connection->select()
                ->from($resource->getTableName('adminnotification_inbox'), ['COUNT(*)'])
                ->where('title = ?', $title)
                ->where('description = ?', $description)
                ->where('severity = ?', MessageInterface::SEVERITY_MAJOR)
        );

        return is_numeric($count) ? (int) $count : 0;
    }
}
