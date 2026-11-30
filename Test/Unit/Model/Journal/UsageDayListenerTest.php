<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Journal;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Journal\UsageDayListener;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageDays;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFactory;
use PHPUnit\Framework\TestCase;

/**
 * Every call is counted on its UTC day and feature, and a count that cannot be written never reaches the caller
 */
class UsageDayListenerTest extends TestCase
{
    /**
     * @var UsageDays
     */
    private UsageDays $usage;
    /**
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->usage = new UsageDays();
        $this->logger = new Logger();
    }

    public function testCallsAreCountedOnTheirUtcDayAndFeature(): void
    {
        $listener = $this->listener(1767225599);

        $listener->onCall($this->call(Outcome::Answered, 120, 40, 2000, false, PriceSource::Catalogue));
        $listener->onCall($this->call(Outcome::TimedOut, 351, 0, 351, true, PriceSource::Manual));
        $listener->onCall($this->call(Outcome::Answered, 10, 5, null, false, null));

        self::assertSame(['2025-12-31'], array_keys($this->usage->days));
        self::assertSame(
            [
                'calls' => 3,
                'failed' => 1,
                'input_tokens' => 481,
                'output_tokens' => 45,
                'cost_nano' => 2351,
                'unpriced' => 1,
                'estimated' => 1,
            ],
            $this->usage->days['2025-12-31']['test_feature']
        );
    }

    public function testACountThatCannotBeWrittenIsLoggedAndSwallowed(): void
    {
        $this->usage->failure = new \RuntimeException('The table is gone.');

        $this->listener(1767225600)->onCall($this->call(Outcome::Answered, 1, 1, 1, false, PriceSource::Catalogue));

        self::assertCount(1, $this->logger->lines);
        self::assertStringStartsWith('critical ', $this->logger->lines[0]);
        self::assertStringContainsString('"feature":"test_feature"', $this->logger->lines[0]);
    }

    private function listener(int $now): UsageDayListener
    {
        return new UsageDayListener($this->usage, new Clock($now), new UtcCalendar(), $this->logger);
    }

    private function call(
        Outcome $outcome,
        int $input,
        int $output,
        ?int $costNano,
        bool $estimated,
        ?PriceSource $source
    ): CallRecordInterface {
        return (new CallRecordFactory())->create(
            'test_feature',
            Ability::Writing,
            $outcome,
            (new UsageFactory())->create($input, $output, 1),
            100,
            'test_provider',
            'test-model',
            '',
            false,
            null,
            null,
            $costNano,
            $estimated,
            $source
        );
    }
}
