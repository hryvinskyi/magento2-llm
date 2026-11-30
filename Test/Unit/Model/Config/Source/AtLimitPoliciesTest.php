<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Config\Source;

use Hryvinskyi\Llm\Model\Config\Source\AtLimitPolicies;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use PHPUnit\Framework\TestCase;

/**
 * The policies offered for a used-up budget are the ones the settings read, pause first
 */
class AtLimitPoliciesTest extends TestCase
{
    public function testEveryPolicyIsOfferedPauseFirst(): void
    {
        $options = (new AtLimitPolicies())->toOptionArray();

        self::assertSame(
            [AtLimitPolicy::Pause->value, AtLimitPolicy::Warn->value],
            array_column($options, 'value')
        );
        self::assertSame(
            array_map(static fn (AtLimitPolicy $policy): string => $policy->value, AtLimitPolicy::cases()),
            array_column($options, 'value')
        );
        self::assertSame('Pause the features until next month', (string) $options[0]['label']);
        self::assertSame('Keep working and warn', (string) $options[1]['label']);
    }
}
