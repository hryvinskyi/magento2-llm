<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Api\Data;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Model\Data\DecisionResult;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Data\WritingResult;
use PHPUnit\Framework\TestCase;

/**
 * Every reason code the core publishes is one a result can carry
 */
class CoreReasonInterfaceTest extends TestCase
{
    public function testEveryPublishedCodeIsAcceptedByBothResults(): void
    {
        $codes = array_filter(
            (new \ReflectionClass(CoreReasonInterface::class))->getConstants(),
            'is_string'
        );

        self::assertCount(16, $codes);
        self::assertSame(count($codes), count(array_unique($codes)), 'No two constants share a code.');
        foreach ($codes as $code) {
            $decision = new DecisionResult(
                Outcome::Failed,
                new Thresholds(0.85, 0.15),
                new Usage(0, 0, 0),
                [],
                '',
                '',
                false,
                $code
            );
            $writing = new WritingResult(Outcome::Failed, new Usage(0, 0, 0), '', null, '', '', $code);

            self::assertSame($code, $decision->getReason());
            self::assertSame($code, $writing->getReason());
        }
    }
}
