<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingRequestFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingResultFactory;
use PHPUnit\Framework\TestCase;

/**
 * The monthly money budget in the flow every call runs through, over fakes of every port.
 *
 * The request sends 45 bytes (15 estimated tokens) with an output cap of 100. Priced at 1 000 and 2 000 billionths
 * of a US dollar per input and output token, it reserves 15 × 1 000 + 100 × 2 000 = 215 000, and an answer that
 * reports 200 input and 20 output tokens costs 200 × 1 000 + 20 × 2 000 = 240 000. The clock is in January 2026.
 */
class MonthlyBudgetFlowTest extends TestCase
{
    private const MONTH = '2026-01';
    private const RESERVATION = 215000;
    private const COST = 240000;

    /**
     * @var MakerFixture
     */
    private MakerFixture $fixture;

    protected function setUp(): void
    {
        $this->fixture = new MakerFixture('writing');
    }

    public function testAPricedCallUnderPauseIsReservedThenSettledWithItsActualCost(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->money->settings->budgetNano = 1000000;
        $this->answers();

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame(self::RESERVATION, $this->fixture->money->store->reserveCalls[0]['amount']);
        self::assertSame(
            [['id' => 1, 'month' => self::MONTH, 'cost' => self::COST]],
            $this->fixture->money->store->settleCalls
        );
        self::assertSame([], $this->fixture->money->store->reservations);
        self::assertSame(self::COST, $this->fixture->money->store->spent[self::MONTH]);
        $record = $this->onlyRecord();
        self::assertSame(self::COST, $record->getCostNano());
        self::assertFalse($record->isCostEstimated());
        self::assertSame(PriceSource::Catalogue, $record->getCostSource());
    }

    public function testACallTheBudgetCannotHoldSendsNothingSpendsNoAttemptAndPausesTheFeatures(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->money->settings->budgetNano = self::RESERVATION - 1;

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::OverBudget, $result->getOutcome());
        self::assertSame(CoreReasonInterface::MONTHLY_BUDGET, $result->getReason());
        self::assertSame([], $this->fixture->writingProtocol->requests);
        self::assertSame([], $this->fixture->budget->reserved);
        self::assertSame([], $this->fixture->listener->records);
        self::assertSame(
            ['AI features are paused until 2026-02-01 (UTC).'],
            array_column($this->fixture->money->notifier->notices, 'description')
        );
    }

    public function testADailyLimitThatRefusesGivesTheMoneyReservationBack(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->money->settings->budgetNano = 1000000;
        $this->fixture->budget->allows = false;

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::OverBudget, $result->getOutcome());
        self::assertSame(CoreReasonInterface::DAILY_LIMIT, $result->getReason());
        self::assertCount(1, $this->fixture->money->store->reserveCalls);
        self::assertSame([], $this->fixture->money->store->reservations);
        self::assertSame([], $this->fixture->money->store->settleCalls);
        self::assertSame([], $this->fixture->writingProtocol->requests);
    }

    public function testUnderWarnNothingIsReservedTheCostIsAddedAndTheUsedUpBudgetIsReported(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->money->settings->budgetNano = 100000;
        $this->fixture->money->settings->policy = AtLimitPolicy::Warn;
        $this->answers();

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame([], $this->fixture->money->store->reserveCalls);
        self::assertSame(
            [['id' => null, 'month' => self::MONTH, 'cost' => self::COST]],
            $this->fixture->money->store->settleCalls
        );
        self::assertSame(
            ["This month's AI budget is used up; requests continue."],
            array_column($this->fixture->money->notifier->notices, 'description')
        );
    }

    public function testAnUnpricedCallIsNeitherReservedNorCountedAndCarriesNoCost(): void
    {
        $this->fixture->money->settings->budgetNano = 1;
        $this->answers();

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame([], $this->fixture->money->store->reserveCalls);
        self::assertSame([], $this->fixture->money->store->settleCalls);
        $record = $this->onlyRecord();
        self::assertNull($record->getCostNano());
        self::assertNull($record->getCostSource());
    }

    public function testAManuallyPricedCallIsReservedSettledAndRecordedLikeACatalogueOne(): void
    {
        $this->price(PriceSource::Manual);
        $this->fixture->money->settings->budgetNano = 1000000;
        $this->answers();

        $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(self::RESERVATION, $this->fixture->money->store->reserveCalls[0]['amount']);
        self::assertSame(self::COST, $this->fixture->money->store->spent[self::MONTH]);
        self::assertSame(PriceSource::Manual, $this->onlyRecord()->getCostSource());
    }

    public function testAManuallyPricedCallIsStoppedLikeACatalogueOne(): void
    {
        $this->price(PriceSource::Manual);
        $this->fixture->money->settings->budgetNano = self::RESERVATION - 1;

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::OverBudget, $result->getOutcome());
        self::assertSame(CoreReasonInterface::MONTHLY_BUDGET, $result->getReason());
        self::assertSame([], $this->fixture->writingProtocol->requests);
    }

    public function testACostThatCannotBeAddedIsLoggedAndTheResultStands(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->money->settings->budgetNano = 1000000;
        $this->fixture->money->settings->policy = AtLimitPolicy::Warn;
        $this->fixture->money->store->unreachable = true;
        $this->answers();

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::Answered, $result->getOutcome());
        self::assertSame(self::COST, $this->onlyRecord()->getCostNano());
        self::assertStringContainsString('could not be added to the month', $this->fixture->log());
        self::assertStringNotContainsString(MakerFixture::CREDENTIAL, $this->fixture->log());
    }

    public function testMoneyThatCannotBeReachedBeforeTheCallEndsItAsFailedWithNothingSent(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->money->settings->budgetNano = 1000000;
        $this->fixture->money->store->unreachable = true;

        $result = $this->fixture->textWriter()->write('test_feature', self::request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::BUDGET, $result->getReason());
        self::assertSame([], $this->fixture->writingProtocol->requests);
        self::assertSame([], $this->fixture->budget->reserved);
    }

    public function testACallThatTimedOutWithoutUsageIsChargedItsEstimatedInput(): void
    {
        $this->price(PriceSource::Catalogue);
        $this->fixture->writingProtocol->script = [(new WritingResultFactory())->unanswered(
            Outcome::TimedOut,
            'test_provider',
            'test-model',
            new Usage(0, 0, 1),
            'timeout'
        )];

        $this->fixture->textWriter()->write('test_feature', self::request());

        $record = $this->onlyRecord();
        self::assertSame(15 * 1000, $record->getCostNano());
        self::assertTrue($record->isCostEstimated());
        self::assertSame(
            [['id' => null, 'month' => self::MONTH, 'cost' => 15 * 1000]],
            $this->fixture->money->store->settleCalls
        );
    }

    /**
     * Price the fixture's provider and model at 1 000 and 2 000 billionths of a dollar per token
     *
     * @param PriceSource $source
     * @return void
     */
    private function price(PriceSource $source): void
    {
        $this->fixture->money->prices->price('test_provider', 'test-model', 1000, 2000, $source);
    }

    /**
     * Script the adapter to answer with 200 input and 20 output tokens
     *
     * @return void
     */
    private function answers(): void
    {
        $this->fixture->writingProtocol->script = [(new WritingResultFactory())->answered(
            'A short answer.',
            null,
            new Usage(200, 20, 1),
            'test_provider',
            'test-model'
        )];
    }

    /**
     * A request of 45 bytes with an output cap of 100 tokens
     *
     * @return WritingRequestInterface
     */
    private static function request(): WritingRequestInterface
    {
        return (new WritingRequestFactory())->create('Summarise the review.', 'The parcel arrived late.', null, 100);
    }

    /**
     * The one record the listeners were told
     *
     * @return CallRecordInterface
     */
    private function onlyRecord(): CallRecordInterface
    {
        self::assertCount(1, $this->fixture->listener->records, 'Expected exactly one record.');

        return $this->fixture->listener->records[0];
    }
}
