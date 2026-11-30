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
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Data\DecisionResult;
use Hryvinskyi\Llm\Model\Data\Thresholds;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Data\WritingResult;
use Hryvinskyi\Llm\Model\Maker\ReasonGrammar;
use Hryvinskyi\Llm\Test\Unit\Fake\ExchangeEndingFactory;
use PHPUnit\Framework\TestCase;

/**
 * Every reason code protocols share is a code the core keeps, an ending can carry, and one that means nothing else
 */
class ProtocolReasonInterfaceTest extends TestCase
{
    public function testEveryCodeFitsTheReasonGrammar(): void
    {
        $grammar = new ReasonGrammar();
        foreach (self::codes() as $name => $code) {
            self::assertSame($code, $grammar->codeOrEmpty($code), $name);
        }
    }

    public function testEveryCodeIsAcceptedByBothResultsAndByAnEnding(): void
    {
        $endings = new ExchangeEndingFactory();
        foreach (self::codes() as $code) {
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
            $writing = new WritingResult(Outcome::Malformed, new Usage(0, 0, 0), '', null, '', '', $code);

            self::assertSame($code, $decision->getReason());
            self::assertSame($code, $writing->getReason());
            self::assertSame($code, $endings->create(Outcome::Failed, $code)->getReason());
        }
    }

    public function testNoCodeMeansAnythingElse(): void
    {
        $codes = self::codes();
        $core = array_filter((new \ReflectionClass(CoreReasonInterface::class))->getConstants(), 'is_string');
        $failures = array_map(
            static fn (TransportFailure $failure): string => $failure->value,
            TransportFailure::cases()
        );

        self::assertCount(12, $codes);
        self::assertSame(count($codes), count(array_unique($codes)), 'No two constants share a code.');
        self::assertSame([], array_values(array_intersect($codes, $core)), 'A shared code is also a core code.');
        self::assertSame([], array_values(array_intersect($codes, $failures)), 'A shared code is a transport failure.');
    }

    /**
     * The published codes by constant name
     *
     * @return array<string, string>
     */
    private static function codes(): array
    {
        return array_filter((new \ReflectionClass(ProtocolReasonInterface::class))->getConstants(), 'is_string');
    }
}
