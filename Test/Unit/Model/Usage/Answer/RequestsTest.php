<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Model\Money\MonthCalendar;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageMonths;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageQuery;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFigures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The endpoints take no free-form query: a month is the current one or one of the twelve before it, a filter one of two
 * words, a feature a registered key, an id a whole number above 0, a page size clamped to 1–50; anything else is
 * refused with its reason
 */
class RequestsTest extends TestCase
{
    use BuildsUsageFeatures;

    /**
     * 15 November 2026, 10:00 UTC
     */
    private const NOW = 1_794_736_800;

    public function testTheMonthsShownAreTheCurrentOneAndTheTwelveBeforeNewestFirst(): void
    {
        $months = $this->months();

        self::assertSame('2026-11', $months->current());
        self::assertSame(
            [
                '2026-11', '2026-10', '2026-09', '2026-08', '2026-07', '2026-06', '2026-05',
                '2026-04', '2026-03', '2026-02', '2026-01', '2025-12', '2025-11',
            ],
            $months->shown()
        );
        self::assertSame('2026-11', $months->requested(null));
        self::assertSame('2026-11', $months->requested(''));
        self::assertSame('2025-11', $months->requested('2025-11'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function monthsNotShown(): array
    {
        return [
            'thirteen before' => ['2025-10'],
            'to come' => ['2026-12'],
            'not a month' => ['2026-13'],
            'free text' => ["2026-11' OR 1=1"],
            'a list' => [['2026-11']],
        ];
    }

    #[DataProvider('monthsNotShown')]
    public function testAMonthNotShownIsRefused(mixed $month): void
    {
        self::assertSame('month', $this->refusalOf(fn (): string => $this->months()->requested($month)));
    }

    public function testALogPageDefaultsToEveryLineOfEveryFeatureTwentyAtATime(): void
    {
        $query = $this->query()->calls([]);

        self::assertFalse($query['filter']->isFailedOnly());
        self::assertSame('', $query['filter']->getFeatureKey());
        self::assertNull($query['before']);
        self::assertSame(20, $query['size']);
    }

    public function testALogPageReadsItsFilterFeatureStartAndClampedSize(): void
    {
        $query = $this->query()->calls(
            ['filter' => 'failed', 'feature' => 'usage_write', 'before' => '120', 'size' => '500']
        );

        self::assertTrue($query['filter']->isFailedOnly());
        self::assertSame('usage_write', $query['filter']->getFeatureKey());
        self::assertSame(120, $query['before']);
        self::assertSame(50, $query['size']);
        self::assertSame(1, $this->query()->calls(['size' => '0'])['size']);
        self::assertSame(1, $this->query()->calls(['size' => '-3'])['size']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function refusedLogPages(): array
    {
        return [
            'an unknown filter' => [['filter' => 'slow'], 'filter'],
            'an unregistered feature' => [['feature' => 'nobody_registers_this'], 'feature'],
            'a feature as a list' => [['feature' => ['usage_write']], 'feature'],
            'a start that is not a number' => [['before' => '12abc'], 'before'],
            'a start of 0' => [['before' => '0'], 'before'],
            'a negative start' => [['before' => '-4'], 'before'],
            'a size that is not a number' => [['size' => 'ten'], 'size'],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param string $reason
     */
    #[DataProvider('refusedLogPages')]
    public function testALogPageOutsideItsRulesIsRefused(array $params, string $reason): void
    {
        self::assertSame($reason, $this->refusalOf(fn (): array => $this->query()->calls($params)));
    }

    public function testALineIsAskedForByAWholeNumberAboveZero(): void
    {
        self::assertSame(41, $this->query()->callId(['id' => '41']));

        foreach ([[], ['id' => ''], ['id' => '0'], ['id' => '4.5'], ['id' => 'x']] as $params) {
            self::assertSame('id', $this->refusalOf(fn (): int => $this->query()->callId($params)));
        }
    }

    public function testASwitchNamesARegisteredFeatureAndATrueOrFalse(): void
    {
        self::assertSame(
            ['key' => 'usage_write', 'enabled' => false],
            $this->query()->featureSwitch(['key' => 'usage_write', 'enabled' => false])
        );

        $refusals = [
            [['enabled' => true], 'feature'],
            [['key' => 'nobody_registers_this', 'enabled' => true], 'feature'],
            [['key' => 'usage_write'], 'enabled'],
            [['key' => 'usage_write', 'enabled' => 'yes'], 'enabled'],
        ];
        foreach ($refusals as [$body, $reason]) {
            self::assertSame($reason, $this->refusalOf(fn (): array => $this->query()->featureSwitch($body)));
        }
    }

    /**
     * The reason a request is refused with
     *
     * @param callable(): mixed $read
     * @return string
     */
    private function refusalOf(callable $read): string
    {
        try {
            $read();
        } catch (InvalidWizardRequestException $refusal) {
            return $refusal->getReason();
        }
        self::fail('The request was read, not refused.');
    }

    /**
     * The months by a clock at NOW
     *
     * @return UsageMonths
     */
    private function months(): UsageMonths
    {
        return new UsageMonths(new MonthCalendar(new Clock(self::NOW)));
    }

    /**
     * The request reader over the test features
     *
     * @return UsageQuery
     */
    private function query(): UsageQuery
    {
        return new UsageQuery(self::usageFeatures(), new UsageFigures());
    }
}
