<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Usage\Answer\ActorWording;
use Hryvinskyi\Llm\Model\Usage\Answer\CallAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\CallLineAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\CallsAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\FailureExplanation;
use Hryvinskyi\Llm\Model\Usage\Answer\ProviderModels;
use Hryvinskyi\Llm\Model\Usage\Answer\ReasonWording;
use Hryvinskyi\Llm\Model\Usage\Answer\UtcTimes;
use Hryvinskyi\Llm\Model\Usage\CallDetail;
use Hryvinskyi\Llm\Model\Usage\CallDetailInterface;
use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\CallLogInterface;
use Hryvinskyi\Llm\Model\Usage\CallLogPage;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;

/**
 * A journal line becomes a row of the log — UTC time in ISO 8601, the feature's name, the subject as data, the tokens
 * and whether they were reported, the cost or null and where its price came from, the reason worded from the code —
 * and the drawer adds the texts, the model's tier, the cost's notes, who asked, the result and the explanation
 */
class CallAnswersTest extends TestCase
{
    use BuildsUsageFeatures;
    use DeclaresTestProviders;

    /**
     * @var ProviderSettings
     */
    private ProviderSettings $providerSettings;

    protected function setUp(): void
    {
        $this->providerSettings = (new ProviderSettings())->setStrongModel('test_writer', 'writer-large');
    }

    public function testAnAnsweredLineIsARowWithItsFactsAsData(): void
    {
        $row = $this->lines()->of(self::usageLine(['subject' => '<script>alert(1)</script>']));

        self::assertSame(
            [
                'id' => 41,
                'at' => '2026-11-14T13:58:40Z',
                'feature' => ['key' => 'usage_write', 'label' => 'Write a line'],
                'subject' => '<script>alert(1)</script>',
                'provider' => 'test_writer',
                'model' => 'writer-model',
                'inputTokens' => 342,
                'outputTokens' => 58,
                'tokensReported' => true,
                'costNano' => 632_000,
                'estimated' => false,
                'priceSource' => 'catalogue',
                'durationMs' => 1400,
                'outcome' => 'answered',
                'reason' => '',
                'reasonText' => null,
            ],
            $row
        );
    }

    public function testATimedOutLineReportsNoTokensAnEstimatedCostAndNoAnswer(): void
    {
        $row = $this->lines()->of(self::usageLine([
            'outcome' => Outcome::TimedOut,
            'reason' => TransportFailure::Timeout->value,
            'inputTokens' => 0,
            'outputTokens' => 0,
            'estimated' => true,
            'costNano' => 351_000,
        ]));

        self::assertFalse($row['tokensReported']);
        self::assertTrue($row['estimated']);
        self::assertSame(351_000, $row['costNano']);
        self::assertSame('No answer', $row['reasonText']);
    }

    public function testAnUnpricedLineHasNoCostAndNoSourceAndAFeatureNobodyRegistersIsNamedByItsKey(): void
    {
        $row = $this->lines()->of(self::usageLine([
            'costNano' => null,
            'source' => null,
            'feature' => 'gone_feature',
            'outcome' => Outcome::Failed,
            'reason' => ProtocolReasonInterface::RATE_LIMITED,
        ]));

        self::assertNull($row['costNano']);
        self::assertNull($row['priceSource']);
        self::assertSame(['key' => 'gone_feature', 'label' => 'gone_feature'], $row['feature']);
        self::assertSame('Asked to slow down', $row['reasonText']);
    }

    public function testAPageOfTheLogCarriesItsRowsTheMonthsCountsAndTheNextId(): void
    {
        $log = $this->createMock(CallLogInterface::class);
        $filter = new CallFilter(true, 'usage_write');
        $log->expects(self::once())->method('page')->with($filter, 50, 2)->willReturn(
            new CallLogPage([self::usageLine(['id' => 49]), self::usageLine(['id' => 48])], 1284, 7, 48)
        );

        $page = (new CallsAnswer($log, $this->lines()))->page($filter, 50, 2);

        self::assertSame([49, 48], array_column($page['lines'], 'id'));
        self::assertSame(['all' => 1284, 'failed' => 7], $page['counts']);
        self::assertSame(48, $page['nextBefore']);
    }

    public function testAnAnsweredRequestCarriesItsTextsTheDefaultModelAndTheFeaturesNotes(): void
    {
        $detail = $this->drawer()->of(new CallDetail(
            self::usageLine(),
            false,
            '{"text": "Joins the page views of one visit."}',
            'Translate the text.',
            '{"text": "Verbindet die Seitenaufrufe."}'
        ));

        self::assertSame('{"text": "Joins the page views of one visit."}', $detail['sent']);
        self::assertSame('Translate the text.', $detail['instructions']);
        self::assertSame('{"text": "Verbindet die Seitenaufrufe."}', $detail['cameBack']);
        self::assertFalse($detail['textsPurged']);
        self::assertSame(['code' => 'test_writer', 'label' => 'Test writer'], $detail['provider']);
        self::assertSame(
            ['name' => 'writer-model', 'tier' => 'default', 'text' => 'writer-model (default model)'],
            $detail['model']
        );
        self::assertSame([], $detail['costNotes']);
        self::assertSame(['kind' => 'admin', 'text' => 'asked by an admin'], $detail['actor']);
        self::assertSame('Shown in the form; saved only when the form is saved', $detail['result']);
        self::assertNull($detail['explanation']);
        self::assertSame('The line and its language leave the store.', $detail['privacyNote']);
    }

    public function testAFailedRequestCarriesNothingThatCameBackItsReasonAndItsExplanation(): void
    {
        $detail = $this->drawer()->of(new CallDetail(
            self::usageLine([
                'outcome' => Outcome::Failed,
                'reason' => ProtocolReasonInterface::UNAUTHORIZED,
                'outputTokens' => 0,
                'inputTokens' => 0,
                'costNano' => 0,
                'actor' => 'cron',
                'model' => 'writer-large',
            ]),
            false,
            'A request.',
            null,
            'Something a failed call should never show.'
        ));

        self::assertNull($detail['cameBack']);
        self::assertSame('Failed: Key refused', $detail['result']);
        self::assertSame('The provider refused the API key. Nothing was billed.', $detail['explanation']);
        self::assertSame(['kind' => 'cron', 'text' => 'the background run'], $detail['actor']);
        self::assertSame('stronger', $detail['model']['tier']);
        self::assertSame('writer-large (stronger model)', $detail['model']['text']);
    }

    public function testTheCostsNotesSayEstimatedEnteredPricesOrNotKnown(): void
    {
        $estimatedManual = $this->drawer()->of(new CallDetail(
            self::usageLine(['estimated' => true, 'source' => PriceSource::Manual, 'outcome' => Outcome::TimedOut]),
            false
        ));
        $unpriced = $this->drawer()->of(new CallDetail(
            self::usageLine(['costNano' => null, 'source' => null, 'model' => 'someone-elses-model']),
            true
        ));

        self::assertSame(
            ['estimated from what was sent', 'at the prices you entered'],
            $estimatedManual['costNotes']
        );
        self::assertSame(['price not known'], $unpriced['costNotes']);
        self::assertNull($unpriced['model']['tier']);
        self::assertSame('someone-elses-model', $unpriced['model']['text']);
        self::assertTrue($unpriced['textsPurged']);
    }

    public function testAnUnknownLineIsNotFound(): void
    {
        $details = $this->createMock(CallDetailInterface::class);
        $details->method('get')->willThrowException(new NoSuchEntityException(__('No such line.')));

        $this->expectException(NoSuchEntityException::class);

        $this->drawer($details)->get(404);
    }

    /**
     * The row mapper over the test features
     *
     * @return CallLineAnswer
     */
    private function lines(): CallLineAnswer
    {
        return new CallLineAnswer(self::usageFeatures(), new ReasonWording(), new UtcTimes());
    }

    /**
     * The drawer's mapper over the test features and providers
     *
     * @param CallDetailInterface|null $details
     * @return CallAnswer
     */
    private function drawer(?CallDetailInterface $details = null): CallAnswer
    {
        return new CallAnswer(
            $details ?? $this->createStub(CallDetailInterface::class),
            $this->lines(),
            self::usageFeatures(),
            self::usagePresentations(),
            self::testProviders(),
            new ProviderModels(
                self::testProviders(),
                $this->providerSettings,
                new EffectiveModel($this->providerSettings)
            ),
            new ReasonWording(),
            new FailureExplanation(),
            new ActorWording()
        );
    }
}
