<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Config\Source;

use Hryvinskyi\Llm\Model\Config\Source\OutputCeilings;
use Hryvinskyi\Llm\Model\Config\Source\Timeouts;
use PHPUnit\Framework\TestCase;

/**
 * The choices of the limits a merchant may set
 */
class LimitSourcesTest extends TestCase
{
    public function testTheTimeoutsAreTenTwentyAndSixtySeconds(): void
    {
        $options = (new Timeouts())->toOptionArray();

        self::assertSame(['10', '20', '60'], array_column($options, 'value'));
        self::assertSame('20 seconds', (string) $options[1]['label']);
    }

    public function testTheLongestAnswerOffersShortRepliesAndLargerToolCalls(): void
    {
        $options = (new OutputCeilings())->toOptionArray();

        self::assertSame(['200', '400', '800', '2048', '4096', '8192'], array_column($options, 'value'));
        self::assertSame('400 tokens', (string) $options[1]['label']);
    }
}
