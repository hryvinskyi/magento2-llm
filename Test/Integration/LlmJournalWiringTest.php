<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Cron\PurgeCalls;
use Hryvinskyi\Llm\Model\Budget\Budget;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetRetentionInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetStoreInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Clock\SystemClock;
use Hryvinskyi\Llm\Model\Data\Factory\CallRecordFactoryAdapter;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Model\Journal\CallRecord;
use Hryvinskyi\Llm\Model\Journal\CallRetentionInterface;
use Hryvinskyi\Llm\Model\Journal\CallStoreInterface;
use Hryvinskyi\Llm\Model\Journal\JournalSettings;
use Hryvinskyi\Llm\Model\Journal\JournalSettingsInterface;
use Hryvinskyi\Llm\Model\ResourceModel\Budget as BudgetResource;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Magento\Cron\Model\ConfigInterface as CronConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every port of the journal and the daily limit resolves through the real container, the record factory builds
 * real records with and without texts, the shipped settings are in place, and the cron configuration knows the
 * purge job, whose class resolves and runs
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class LlmJournalWiringTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * @param class-string $port
     * @param class-string $implementation
     */
    #[DataProvider('ports')]
    public function testEveryPortResolvesToItsImplementation(string $port, string $implementation): void
    {
        self::assertInstanceOf($implementation, $this->service($port));
    }

    public function testTheRecordFactoryBuildsRealRecords(): void
    {
        $records = $this->service(CallRecordFactoryInterface::class);
        $usage = $this->service(UsageFactoryInterface::class)->create(10, 2, 1);

        $withTexts = $records->create(
            'test_feature',
            Ability::Writing,
            Outcome::Answered,
            $usage,
            50,
            'test_provider',
            'test-model',
            '',
            false,
            'asked',
            'answered'
        );
        $without = $records->create(
            'test_feature',
            Ability::Decision,
            Outcome::TimedOut,
            $usage,
            30000,
            '',
            '',
            'timeout'
        );

        self::assertInstanceOf(CallRecord::class, $withTexts);
        self::assertSame('asked', $withTexts->getRequestText());
        self::assertSame('answered', $withTexts->getAnswerText());
        self::assertNull($without->getRequestText());
        self::assertNull($without->getAnswerText());
        self::assertSame('timeout', $without->getReason());
    }

    public function testTheListenerPoolIsBuiltWithTheJournal(): void
    {
        self::assertInstanceOf(CallListeners::class, $this->service(CallListeners::class));
    }

    public function testTheShippedJournalSettingsAreInPlace(): void
    {
        $config = $this->service(ScopeConfigInterface::class);
        $settings = $this->service(JournalSettingsInterface::class);

        self::assertTrue($config->isSetFlag(JournalSettings::PATH_KEEP_TEXTS));
        self::assertSame('90', self::scalar($config->getValue(JournalSettings::PATH_TEXT_DAYS)));
        self::assertSame('90', self::scalar($config->getValue(JournalSettings::PATH_RETENTION_DAYS)));
        self::assertTrue($settings->keepsTexts());
        self::assertSame(90, $settings->textDays());
        self::assertSame(90, $settings->retentionDays());
    }

    public function testTheCronConfigurationKnowsThePurgeJobAndItRuns(): void
    {
        $jobs = $this->service(CronConfigInterface::class)->getJobs();
        $group = $jobs['default'] ?? null;
        $job = is_array($group) ? ($group['hryvinskyi_llm_purge_calls'] ?? null) : null;
        if (!is_array($job)) {
            self::fail('The purge job is not in the default cron group.');
        }

        self::assertSame(PurgeCalls::class, $job['instance'] ?? null);
        self::assertSame('execute', $job['method'] ?? null);
        self::assertMatchesRegularExpression(
            '/^([1-9]|[1-5][0-9]) [0-9]{1,2} \* \* \*$/',
            self::scalar($job['schedule'] ?? null),
            'The purge runs once a day, at a minute other than :00.'
        );

        $this->newInstance(PurgeCalls::class)->execute();
    }

    /**
     * A value as text
     *
     * @param mixed $value
     * @return string
     */
    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @return array<string, array{0: class-string, 1: class-string}>
     */
    public static function ports(): array
    {
        return [
            'budget' => [BudgetInterface::class, Budget::class],
            'budget store' => [BudgetStoreInterface::class, BudgetResource::class],
            'budget retention' => [BudgetRetentionInterface::class, BudgetResource::class],
            'call store' => [CallStoreInterface::class, CallResource::class],
            'call retention' => [CallRetentionInterface::class, CallResource::class],
            'call record factory' => [CallRecordFactoryInterface::class, CallRecordFactoryAdapter::class],
            'clock' => [ClockInterface::class, SystemClock::class],
            'journal settings' => [JournalSettingsInterface::class, JournalSettings::class],
        ];
    }
}
