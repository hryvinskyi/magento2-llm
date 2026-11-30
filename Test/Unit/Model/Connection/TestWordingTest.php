<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Model\Connection\ConnectionTestResult;
use Hryvinskyi\Llm\Model\Connection\RefusalWording;
use Hryvinskyi\Llm\Model\Connection\TestWording;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

/**
 * Every test result is worded from its reason codes alone: a word, a note and a line that names the origin, never
 * a status code
 */
class TestWordingTest extends TestCase
{
    private const ORIGIN = 'https://api.example.com';

    public function testEveryReasonHasAWordANoteAndALine(): void
    {
        $wording = $this->wording();

        foreach (ConnectionTestReason::cases() as $reason) {
            $result = $this->resultOf($reason);
            foreach ($this->phrases($wording, $result, 'test_hosted') as $kind => $phrase) {
                self::assertNotSame('', trim($phrase->render()), $reason->value . ' has no ' . $kind);
            }
        }
    }

    public function testNoPhraseNamesAStatusNumber(): void
    {
        $wording = $this->wording();

        foreach (ConnectionTestReason::cases() as $reason) {
            foreach (['test_hosted', 'test_custom'] as $provider) {
                foreach ($this->phrases($wording, $this->resultOf($reason), $provider) as $kind => $phrase) {
                    self::assertDoesNotMatchRegularExpression(
                        '/(?<![0-9])[1-5][0-9]{2}(?![0-9])/',
                        $phrase->render(),
                        $reason->value . ' ' . $kind
                    );
                }
            }
        }
    }

    public function testTheLineNamesTheOrigin(): void
    {
        $wording = $this->wording();

        foreach (ConnectionTestReason::cases() as $reason) {
            self::assertStringStartsWith(
                self::ORIGIN . ' · ',
                $wording->lineFor($this->resultOf($reason))->render(),
                $reason->value
            );
        }
    }

    public function testALineWithoutAnOriginIsTheOutcomeAlone(): void
    {
        $line = $this->wording()->lineFor(new ConnectionTestResult(ConnectionTestReason::UnknownProvider));

        self::assertSame('not sent', $line->render());
    }

    public function testAListedResultCountsItsModelsAndNamesNone(): void
    {
        $wording = $this->wording();
        $result = new ConnectionTestResult(
            ConnectionTestReason::Ok,
            ['model-a', 'model-b', 'model-c'],
            true,
            self::ORIGIN
        );

        self::assertSame('Connected', $wording->wordFor($result)->render());
        self::assertSame('3 models available to this key.', $wording->noteFor($result, 'test_hosted')->render());
        self::assertSame(self::ORIGIN . ' · 3 models', $wording->lineFor($result)->render());
        foreach ($this->phrases($wording, $result, 'test_hosted') as $phrase) {
            self::assertStringNotContainsString('model-a', $phrase->render());
        }
    }

    public function testOneModelIsSaidInTheSingular(): void
    {
        $result = new ConnectionTestResult(ConnectionTestReason::Ok, ['model-a'], true, self::ORIGIN);

        self::assertSame('1 model available to this key.', $this->wording()->noteFor($result, 'test_hosted')->render());
        self::assertSame(self::ORIGIN . ' · 1 model', $this->wording()->lineFor($result)->render());
    }

    public function testAnEmptyListAsksForTheModelId(): void
    {
        $result = new ConnectionTestResult(ConnectionTestReason::Ok, [], true, self::ORIGIN);

        self::assertStringContainsString(
            'Enter the model ID',
            $this->wording()->noteFor($result, 'test_hosted')->render()
        );
    }

    public function testATimeoutSaysHowLongItWaited(): void
    {
        $line = $this->wording()->lineFor($this->resultOf(ConnectionTestReason::Timeout));

        self::assertSame(self::ORIGIN . ' · no answer after 10 s', $line->render());
    }

    public function testNotFoundHasANoteForAnEndpointTheMerchantTypedAndOneForAProvidersOwn(): void
    {
        $wording = $this->wording();
        $result = $this->resultOf(ConnectionTestReason::NotFound);

        self::assertSame(
            'This address answers but does not list its models. Enter the model ID in the next step.',
            $wording->noteFor($result, 'test_custom')->render()
        );
        self::assertSame(
            'The provider did not recognise the address.',
            $wording->noteFor($result, 'test_hosted')->render()
        );
        self::assertSame(
            'The provider did not recognise the address.',
            $wording->noteFor($result, 'gone')->render()
        );
    }

    public function testARefusalIsWordedByTheRefusalsSentence(): void
    {
        $result = new ConnectionTestResult(
            ConnectionTestReason::CredentialRequired,
            [],
            false,
            self::ORIGIN,
            ConnectionRefusal::OriginMismatch
        );

        self::assertSame(
            (new RefusalWording())->sentenceFor(ConnectionRefusal::OriginMismatch)->render(),
            $this->wording()->noteFor($result, 'test_hosted')->render()
        );
        self::assertSame('Key needed', $this->wording()->wordFor($result)->render());
    }

    /**
     * The three phrases of a result
     *
     * @return array{word: Phrase, note: Phrase, line: Phrase}
     */
    private function phrases(TestWording $wording, ConnectionTestResultInterface $result, string $provider): array
    {
        return [
            'word' => $wording->wordFor($result),
            'note' => $wording->noteFor($result, $provider),
            'line' => $wording->lineFor($result),
        ];
    }

    /**
     * A result of a reason, at the test origin; a list of two models for ok, a refusal where the reason takes one
     */
    private function resultOf(ConnectionTestReason $reason): ConnectionTestResultInterface
    {
        $refusals = [
            ConnectionTestReason::NotConfigured->value => ConnectionRefusal::NoCredential,
            ConnectionTestReason::CredentialRequired->value => ConnectionRefusal::OriginMismatch,
        ];
        $listed = $reason === ConnectionTestReason::Ok;

        return new ConnectionTestResult(
            $reason,
            $listed ? ['model-a', 'model-b'] : [],
            $listed,
            self::ORIGIN,
            $refusals[$reason->value] ?? null
        );
    }

    private function wording(): TestWording
    {
        $providers = new ProviderRegistry(new ProviderFactory(), [
            'test_hosted' => [
                'label' => 'Test hosted',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'default_endpoint' => self::ORIGIN,
            ],
            'test_custom' => [
                'label' => 'Test custom',
                'protocol' => 'test_protocol',
                'abilities' => ['writing'],
                'requires_endpoint' => true,
            ],
        ]);

        return new TestWording($providers, new RefusalWording(), 10);
    }
}
