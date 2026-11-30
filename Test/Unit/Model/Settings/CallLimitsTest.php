<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Settings;

use Hryvinskyi\Llm\Model\Settings\CallLimits;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;
use Hryvinskyi\Llm\Model\Settings\ConfigModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\ScopeConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The limits every call keeps: a stored value within its range counts, anything else is the default
 */
class CallLimitsTest extends TestCase
{
    /**
     * @param string $stored
     * @param int $expected
     */
    #[DataProvider('timeouts')]
    public function testTheTimeoutIsTheStoredValueWhenUsableElseTwentySeconds(string $stored, int $expected): void
    {
        self::assertSame($expected, (new CallLimits(new ModuleSettings(timeout: $stored)))->timeoutSeconds());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function timeouts(): array
    {
        return [
            'stored 10' => ['10', 10],
            'stored 20' => ['20', 20],
            'stored 60' => ['60', 60],
            'the most a request waits' => ['120', 120],
            'nothing stored' => ['', 20],
            'stored 0' => ['0', 20],
            'stored -5' => ['-5', 20],
            'stored 999' => ['999', 20],
            'abc' => ['abc', 20],
            'a decimal' => ['10.5', 20],
            'too many digits to read' => ['99999999999999999999', 20],
        ];
    }

    /**
     * @param string $stored
     * @param int $expected
     */
    #[DataProvider('ceilings')]
    public function testTheLongestAnswerIsTheStoredValueWhenUsableElseFourHundredTokens(
        string $stored,
        int $expected
    ): void {
        self::assertSame($expected, (new CallLimits(new ModuleSettings(maxOutputTokens: $stored)))->outputCeiling());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function ceilings(): array
    {
        return [
            'stored 200' => ['200', 200],
            'stored 400' => ['400', 400],
            'stored 800' => ['800', 800],
            'the most a request allows' => ['64000', 64000],
            'nothing stored' => ['', 400],
            'stored 0' => ['0', 400],
            'stored -5' => ['-5', 400],
            'above the most a request allows' => ['64001', 400],
            'abc' => ['abc', 400],
        ];
    }

    public function testTheLimitsAreReadFromTheirPublishedPaths(): void
    {
        $limits = new CallLimits(new ConfigModuleSettings(new ScopeConfig([
            ConfigModuleSettings::PATH_TIMEOUT => ' 60 ',
            ConfigModuleSettings::PATH_MAX_OUTPUT_TOKENS => '800',
        ])));

        self::assertSame(60, $limits->timeoutSeconds());
        self::assertSame(800, $limits->outputCeiling());
    }

    public function testNothingStoredReadsAsTheDefaults(): void
    {
        $limits = new CallLimits(new ConfigModuleSettings(new ScopeConfig()));

        self::assertSame(CallLimitsInterface::DEFAULT_TIMEOUT_SECONDS, $limits->timeoutSeconds());
        self::assertSame(CallLimitsInterface::DEFAULT_OUTPUT_CEILING, $limits->outputCeiling());
        self::assertSame(20, CallLimitsInterface::DEFAULT_TIMEOUT_SECONDS);
        self::assertSame(400, CallLimitsInterface::DEFAULT_OUTPUT_CEILING);
    }
}
