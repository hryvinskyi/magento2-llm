<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Model\Connection\RefusalWording;
use PHPUnit\Framework\TestCase;

/**
 * The admin's sentence for each refusal
 */
class RefusalWordingTest extends TestCase
{
    public function testEveryRefusalHasASentence(): void
    {
        $wording = new RefusalWording();

        foreach (ConnectionRefusal::cases() as $refusal) {
            self::assertNotSame('', trim($wording->sentenceFor($refusal)->render()), $refusal->value);
        }
    }

    public function testTheModelHoldingTheKeyIsSaidWithoutAnyValue(): void
    {
        $sentence = (new RefusalWording())->sentenceFor(ConnectionRefusal::ModelHoldsCredential);

        self::assertStringContainsString('model field holds the API key', $sentence->render());
        self::assertSame([], $sentence->getArguments(), 'The sentence takes no value, so it can echo none.');
    }
}
