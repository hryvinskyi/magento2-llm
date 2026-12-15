<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Transport;

use Hryvinskyi\Llm\Model\Transport\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Secrets are taken out of a text wherever they occur
 */
class RedactorTest extends TestCase
{
    private const KEY = 'sk-test-credential-5f3a';

    public function testTheCredentialAndAHeaderValueInsideALongerTextAreTakenOut(): void
    {
        $text = 'Failed: Bearer ' . self::KEY . ' sent with X-Test: header-value-7781 to https://llm.test.example';

        $redacted = (new Redactor())->redact($text, [self::KEY, 'header-value-7781']);

        self::assertSame(
            'Failed: Bearer [redacted] sent with X-Test: [redacted] to https://llm.test.example',
            $redacted
        );
    }

    public function testAPercentEncodedSecretIsTakenOutToo(): void
    {
        $secret = 'key/with+symbols==';

        $redacted = (new Redactor())->redact('url: /v1?k=' . rawurlencode($secret) . '&raw=' . $secret, [$secret]);

        self::assertSame('url: /v1?k=[redacted]&raw=[redacted]', $redacted);
    }

    public function testASecretThatContainsAnotherIsTakenOutWhole(): void
    {
        $redacted = (new Redactor())->redact('Bearer ' . self::KEY, ['test', 'Bearer ' . self::KEY]);

        self::assertSame('[redacted]', $redacted);
    }

    public function testAValueShorterThanFourCharactersIsLeftAlone(): void
    {
        $text = 'Connection to the endpoint failed';

        self::assertSame($text, (new Redactor())->redact($text, ['the', 'on', '']));
    }

    public function testATextWithNothingToRedactIsReturnedAsItIs(): void
    {
        $text = 'Could not connect to server (cURL error 7)';

        self::assertSame($text, (new Redactor())->redact($text, [self::KEY]));
        self::assertSame($text, (new Redactor())->redact($text, []));
    }

    #[DataProvider('scalarCredentials')]
    public function testScalarJsonValuesThatContainCredentialsAreRedacted(string $value, string $credential): void
    {
        $redacted = (new Redactor())->redactJson('{"input":[' . $value . ',42]}', [$credential]);

        self::assertSame('{"input":["[redacted]",42]}', $redacted);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function scalarCredentials(): array
    {
        return [
            'a credential embedded in an integer' => ['9012345', '1234'],
            'a credential ending in the fractional zero' => ['8024.0', '024.0'],
            'a credential matching a boolean literal' => ['false', 'false'],
            'a credential matching the null literal' => ['null', 'null'],
        ];
    }
}
