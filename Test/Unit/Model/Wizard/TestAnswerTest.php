<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Model\Connection\ConnectionTestResult;
use Hryvinskyi\Llm\Model\Connection\RefusalWording;
use Hryvinskyi\Llm\Model\Connection\TestWording;
use Hryvinskyi\Llm\Model\Wizard\TestAnswer;
use PHPUnit\Framework\TestCase;

/**
 * A test's answer carries its reason codes, the model ids and the screens' three phrases for it, for every reason
 */
class TestAnswerTest extends TestCase
{
    use BuildsTheConnection;

    public function testARefusedTestAnswersItsRefusalAndTheRefusalsSentence(): void
    {
        $result = new ConnectionTestResult(
            ConnectionTestReason::CredentialRequired,
            [],
            false,
            'https://new.test.example',
            ConnectionRefusal::OriginMismatch
        );

        $answer = $this->answer()->of($result, 'test_compatible');

        self::assertFalse($answer['successful']);
        self::assertSame('credential_required', $answer['reason']);
        self::assertSame('origin_mismatch', $answer['refusal']);
        self::assertSame([], $answer['models']);
        self::assertSame(
            (new RefusalWording())->sentenceFor(ConnectionRefusal::OriginMismatch)->render(),
            $answer['note']
        );
    }

    public function testEveryReasonIsAnsweredWithItsCodeAndThreePhrases(): void
    {
        foreach (ConnectionTestReason::cases() as $reason) {
            $result = new ConnectionTestResult($reason, [], false, 'https://hosted.test.example');
            $answer = $this->answer()->of($result, 'test_hosted');

            self::assertSame($reason->value, $answer['reason']);
            foreach (['word', 'note', 'line'] as $phrase) {
                self::assertNotSame('', $answer[$phrase], $reason->value . ' ' . $phrase);
            }
        }
    }

    private function answer(): TestAnswer
    {
        return new TestAnswer(new TestWording(self::connectionProviders(), new RefusalWording(), 10));
    }
}
