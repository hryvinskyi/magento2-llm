<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage;

use Hryvinskyi\Llm\Model\Clock\UtcCalendar;
use Hryvinskyi\Llm\Model\Maker\CallTexts;
use Hryvinskyi\Llm\Model\Maker\DecisionPrompt;
use Hryvinskyi\Llm\Model\Usage\CallDetails;
use Hryvinskyi\Llm\Model\Usage\CallLines;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLogStore;
use Hryvinskyi\Llm\Test\Unit\Fake\Clock;
use Hryvinskyi\Llm\Test\Unit\Fake\JournalSettings;
use Hryvinskyi\Llm\Test\Unit\Fake\UsageFigures;
use Hryvinskyi\Llm\Test\Unit\Fake\WritingRequestFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;

/**
 * One line with its texts: a writing's request split into input and instructions, anything else whole, and whether
 * the texts are gone because they outlived their days. The clock reads 15 November 2026; texts stay 90 days.
 */
class CallDetailsTest extends TestCase
{
    private const NOW = 1794700800;

    /**
     * @var CallLogStore
     */
    private CallLogStore $store;

    protected function setUp(): void
    {
        $this->store = new CallLogStore();
    }

    public function testAWritingsRequestIsSplitIntoItsInputAndInstructions(): void
    {
        $request = (new WritingRequestFactory())->create(
            'Translate into German.',
            'Joins the page views of one visit.'
        );
        $this->store->add(
            7,
            ['subject' => '_clsk · en → de'],
            $this->texts()->writingRequest($request),
            'Verbindet …'
        );

        $detail = $this->details()->get(7);

        self::assertSame(7, $detail->getLine()->getCallId());
        self::assertSame('_clsk · en → de', $detail->getLine()->getSubject());
        self::assertSame('Joins the page views of one visit.', $detail->getInput());
        self::assertSame('Translate into German.', $detail->getInstructions());
        self::assertSame('Verbindet …', $detail->getAnswer());
        self::assertFalse($detail->areTextsPurged());
    }

    public function testATextTheJournalCutIsShownWholeAsTheInput(): void
    {
        $cut = '{"instructions":"Translate.","input":"The parcel arrived late and the box was open. Please …';
        $this->store->add(8, [], $cut, null);

        $detail = $this->details()->get(8);

        self::assertSame($cut, $detail->getInput());
        self::assertNull($detail->getInstructions());
        self::assertNull($detail->getAnswer());
    }

    public function testTextsGoneFromALineOlderThanTheirDaysArePurged(): void
    {
        $this->store->add(9, ['created_at' => '2026-08-16 23:59:59']);
        $this->store->add(10, ['created_at' => '2026-08-17 00:00:00']);

        self::assertTrue($this->details()->get(9)->areTextsPurged());
        self::assertFalse($this->details()->get(10)->areTextsPurged(), 'Within the days, texts were never kept.');
        self::assertNull($this->details()->get(9)->getInput());
    }

    public function testAnUnknownLineIsNotFound(): void
    {
        $this->expectException(NoSuchEntityException::class);

        $this->details()->get(404);
    }

    private function details(): CallDetails
    {
        return new CallDetails(
            $this->store,
            new CallLines(new UsageFigures()),
            $this->texts(),
            new JournalSettings(true, 90, 90),
            new Clock(self::NOW),
            new UtcCalendar(),
            new UsageFigures()
        );
    }

    private function texts(): CallTexts
    {
        return new CallTexts(new DecisionPrompt());
    }
}
