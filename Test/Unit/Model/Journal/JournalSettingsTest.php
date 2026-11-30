<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Journal;

use Hryvinskyi\Llm\Model\Journal\JournalSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ScopeConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The journal's settings are read defensively: a value outside its range reads as the default, and texts never
 * outlive their line
 */
class JournalSettingsTest extends TestCase
{
    public function testNothingStoredKeepsNoTextsAndTheDefaultDays(): void
    {
        $settings = new JournalSettings(new ScopeConfig());

        self::assertFalse($settings->keepsTexts(), 'Without the shipped flag nothing says texts are kept.');
        self::assertSame(90, $settings->textDays());
        self::assertSame(90, $settings->retentionDays());
    }

    public function testStoredValuesWithinTheirRangeAreRead(): void
    {
        $settings = new JournalSettings(new ScopeConfig([
            JournalSettings::PATH_KEEP_TEXTS => '1',
            JournalSettings::PATH_TEXT_DAYS => ' 30 ',
            JournalSettings::PATH_RETENTION_DAYS => '400',
        ]));

        self::assertTrue($settings->keepsTexts());
        self::assertSame(30, $settings->textDays());
        self::assertSame(400, $settings->retentionDays());
    }

    public function testTextsAreKeptNoLongerThanTheirLine(): void
    {
        $settings = new JournalSettings(new ScopeConfig([
            JournalSettings::PATH_TEXT_DAYS => '90',
            JournalSettings::PATH_RETENTION_DAYS => '1',
        ]));

        self::assertSame(1, $settings->textDays());
        self::assertSame(1, $settings->retentionDays());
    }

    #[DataProvider('outOfRange')]
    public function testAValueOutsideItsRangeReadsAsTheDefault(mixed $textDays, mixed $retentionDays): void
    {
        $settings = new JournalSettings(new ScopeConfig([
            JournalSettings::PATH_TEXT_DAYS => $textDays,
            JournalSettings::PATH_RETENTION_DAYS => $retentionDays,
        ]));

        self::assertSame(90, $settings->textDays());
        self::assertSame(90, $settings->retentionDays());
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function outOfRange(): array
    {
        return [
            'zero' => ['0', '0'],
            'above the maximum' => ['91', '731'],
            'negative' => ['-3', '-3'],
            'a fraction' => ['3.5', '30.5'],
            'not a number' => ['week', 'year'],
            'empty' => ['', ''],
            'not a scalar' => [['7'], ['90']],
            'far too long' => ['0000000007', '0000000090'],
        ];
    }

    public function testTheMaximumIsInRange(): void
    {
        $settings = new JournalSettings(new ScopeConfig([JournalSettings::PATH_RETENTION_DAYS => 730]));

        self::assertSame(730, $settings->retentionDays());
    }
}
