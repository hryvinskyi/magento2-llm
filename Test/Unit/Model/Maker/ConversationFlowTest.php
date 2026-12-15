<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Maker;

use Hryvinskyi\Llm\Api\Data\ConversationRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolPoolInterface;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationJson;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTools;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTurnData;
use Hryvinskyi\Llm\Model\Data\ConversationResult;
use Hryvinskyi\Llm\Model\Data\Usage;
use Hryvinskyi\Llm\Model\Maker\Conversation;
use Hryvinskyi\Llm\Model\Maker\ConversationCall;
use Hryvinskyi\Llm\Model\Maker\ConversationTexts;
use Hryvinskyi\Llm\Model\Schema\SchemaRules;
use Hryvinskyi\Llm\Test\Unit\Fake\CallLimits;
use Hryvinskyi\Llm\Test\Unit\Fake\CallRecordFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ConversationFlowTest extends TestCase
{
    private const FEATURE = 'test_feature';

    /**
     * @param string $key
     * @param string $ability
     * @param string|null $area
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('guardCases')]
    public function testTheConversationGuardsRunBeforeSettings(
        string $key,
        string $ability,
        ?string $area,
        string $exception
    ): void {
        $fixture = new MakerFixture($ability);
        $fixture->area->forbiddenArea = $area;

        try {
            $this->maker($fixture)->converse($key, $this->request());
            self::fail('Expected a programming error.');
        } catch (ForbiddenAreaException | UnknownFeatureException | InvalidRequestException $failure) {
            self::assertInstanceOf($exception, $failure);
            if ($failure instanceof InvalidRequestException) {
                self::assertSame(InvalidRequestException::REASON_ABILITY, $failure->getReason());
            }
            self::assertSame(0, $fixture->settings->reads);
        }
    }

    /**
     * @return array<string, array{string,string,?string,class-string<\Throwable>}>
     */
    public static function guardCases(): array
    {
        return [
            'forbidden area before unknown feature' => [
                'missing', 'conversation', 'frontend', ForbiddenAreaException::class,
            ],
            'unknown feature in allowed area' => ['missing', 'conversation', null, UnknownFeatureException::class],
            'writing feature in allowed area' => [self::FEATURE, 'writing', null, InvalidRequestException::class],
        ];
    }

    /**
     * @param FeatureState|null $stop
     * @param bool $hasConnection
     * @param Outcome $expectedOutcome
     * @param string $reason
     */
    #[DataProvider('unsentCases')]
    public function testAnUnservedFeatureDoesNotOpenAnyBudget(
        ?FeatureState $stop,
        bool $hasConnection,
        Outcome $expectedOutcome,
        string $reason
    ): void {
        $fixture = new MakerFixture('conversation');
        $fixture->setSettings($expectedOutcome !== Outcome::Off, $hasConnection);
        $fixture->settings->stop = $stop;
        $this->price($fixture);

        $result = $this->maker($fixture)->converse(self::FEATURE, $this->request());

        self::assertSame($expectedOutcome, $result->getOutcome());
        self::assertSame($reason, $result->getReason());
        self::assertSame(0, $result->getUsage()->getRequests());
        self::assertSame([], $fixture->money->store->reserveCalls);
        self::assertSame([], $fixture->budget->reserved);
        self::assertSame([], $fixture->listener->records);
    }

    /**
     * @return array<string, array{?FeatureState,bool,Outcome,string}>
     */
    public static function unsentCases(): array
    {
        return [
            'module disabled' => [FeatureState::ModuleOff, false, Outcome::Off, CoreReasonInterface::MODULE_OFF],
            'feature disabled' => [FeatureState::FeatureOff, false, Outcome::Off, CoreReasonInterface::FEATURE_OFF],
            'no connection' => [FeatureState::NotConfigured, false, Outcome::NotConfigured, ''],
            'no conversation adapter' => [null, true, Outcome::NotConfigured, ''],
            'paused key' => [
                FeatureState::KeyRefused, false, Outcome::NotConfigured, CoreReasonInterface::CREDENTIAL_REFUSED,
            ],
        ];
    }

    public function testTheReservationIncludesHistoryToolsAndContinuationWithTheWireCap(): void
    {
        $fixture = new MakerFixture('conversation');
        $this->price($fixture);
        $limits = $this->createStub(CallLimits::class);
        $limits->method('outputCeiling')->willReturnOnConsecutiveCalls(8, 20);
        $fixture->limits = $limits;
        $request = $this->request();
        $protocol = $this->createMock(ConversationProtocolInterface::class);
        $protocol->expects(self::once())->method('converse')
            ->with($fixture->connection, self::callback(static function (ConversationRequestInterface $sent): bool {
                return $sent->getMaxOutputTokens() === 8;
            }))
            ->willReturn($this->reply(Outcome::Failed, [], '', new Usage(3, 2, 1)));

        $result = $this->maker($fixture, $protocol)->converse(self::FEATURE, $request);

        // The serialized history includes the 120-byte provider context, though the journal discards it.
        // System text, compact message JSON and compact tool JSON occupy 605 bytes, rounded to 202 tokens.
        self::assertSame(218000, $fixture->money->store->reserveCalls[0]['amount']);
        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame([], $fixture->money->store->reservations);
    }

    public function testAnUnpricedTurnCanPassAnExhaustedMoneyBudget(): void
    {
        $fixture = new MakerFixture('conversation');
        $fixture->money->settings->budgetNano = 1;
        $fixture->money->store->spent['2026-01'] = 1;
        $protocol = $this->createMock(ConversationProtocolInterface::class);
        $protocol->expects(self::once())->method('converse')
            ->willReturn($this->reply(Outcome::Failed, [], '', new Usage(3, 2, 1)));

        $this->maker($fixture, $protocol)->converse(self::FEATURE, $this->request());

        self::assertNull($fixture->listener->records[0]->getCostNano());
        self::assertSame([], $fixture->money->store->reserveCalls);
        self::assertSame([], $fixture->money->store->settleCalls);
    }

    public function testAFailedCapPreparationLeavesBothBudgetsUntouched(): void
    {
        $fixture = new MakerFixture('conversation');
        $this->price($fixture);
        $fixture->limits->outputCeiling = 8;
        $protocol = $this->createMock(ConversationProtocolInterface::class);
        $protocol->expects(self::never())->method('converse');
        $requests = $this->createStub(ConversationRequestFactoryInterface::class);
        $requests->method('create')->willThrowException(
            new InvalidRequestException(InvalidRequestException::REASON_INPUT, 'Invalid transcript.')
        );

        $result = $this->maker($fixture, $protocol, $requests)->converse(self::FEATURE, $this->request());

        self::assertSame(Outcome::Failed, $result->getOutcome());
        self::assertSame(CoreReasonInterface::SETTINGS, $result->getReason());
        self::assertSame([], $fixture->money->store->reserveCalls);
        self::assertSame([], $fixture->budget->reserved);
        self::assertSame([], $fixture->listener->records);
    }

    /**
     * @param string $id
     * @param string $name
     * @param \stdClass $input
     * @param string $stop
     */
    #[DataProvider('malformedCases')]
    public function testAResultWithUnusableCallsKeepsUsageAndNeverOffersAnAction(
        string $id,
        string $name,
        \stdClass $input,
        string $stop = ConversationResultInterface::STOP_TOOL_USE
    ): void {
        $fixture = new MakerFixture('conversation');
        $this->price($fixture);
        $protocol = $this->createStub(ConversationProtocolInterface::class);
        $protocol->method('converse')->willReturn($this->reply(
            Outcome::Answered,
            [['id' => $id, 'name' => $name, 'input' => $input]],
            $stop,
            new Usage(3, 2, 2)
        ));

        $result = $this->maker($fixture, $protocol)->converse(self::FEATURE, $this->request());

        self::assertSame(Outcome::Malformed, $result->getOutcome());
        self::assertSame([], $result->getToolCalls());
        self::assertSame(3, $result->getUsage()->getInputTokens());
        self::assertSame(2, $result->getUsage()->getOutputTokens());
        self::assertSame([[self::FEATURE, 1]], $fixture->budget->added);
        self::assertSame(7000, $fixture->listener->records[0]->getCostNano());
        self::assertNull($fixture->listener->records[0]->getAnswerText());
    }

    /**
     * @return array<string, array{string,string,\stdClass,3?:string}>
     */
    public static function malformedCases(): array
    {
        return [
            'undeclared name' => ['new_id', 'unknown', (object) ['key' => 'current']],
            'arguments missing a required field' => ['new_id', 'look_up', (object) []],
            'call ID reused from history' => ['earlier', 'look_up', (object) ['key' => 'current']],
            'truncated tool batch' => [
                'new_id', 'look_up', (object) ['key' => 'current'], ConversationResultInterface::STOP_MAX_TOKENS,
            ],
        ];
    }

    private function maker(
        MakerFixture $fixture,
        ?ConversationProtocolInterface $protocol = null,
        ?ConversationRequestFactoryInterface $requests = null
    ): Conversation {
        $pool = $this->createStub(ConversationProtocolPoolInterface::class);
        $pool->method('conversation')->willReturnMap([['test_protocol', $protocol]]);
        if ($requests === null) {
            $requests = $this->createStub(ConversationRequestFactoryInterface::class);
            $requests->method('create')->willReturnCallback(
                fn (string $system, array $messages, array $tools, int $cap): ConversationRequestInterface =>
                    $this->request($cap)
            );
        }
        $results = $this->createStub(ConversationResultFactoryInterface::class);
        $json = new ConversationJson();
        $turnData = new ConversationTurnData($json);
        $results->method('answered')->willReturnCallback(
            static fn (
                string $text,
                array $toolCalls,
                string $stopReason,
                UsageInterface $usage,
                string $provider,
                string $model,
                ?array $continuation = null
            ): ConversationResultInterface => new ConversationResult(
                $json,
                $turnData,
                Outcome::Answered,
                $usage,
                $text,
                $stopReason,
                $provider,
                $model,
                answer: (object) ['toolCalls' => $toolCalls, 'continuation' => $continuation]
            )
        );
        $results->method('unanswered')->willReturnCallback(
            fn (
                Outcome $outcome,
                string $provider = '',
                string $model = '',
                ?UsageInterface $usage = null,
                string $reason = ''
            ): ConversationResultInterface => $this->reply($outcome, [], '', $usage ?? new Usage(0, 0, 0), $reason)
        );

        return new Conversation(
            $fixture->flow(),
            new ConversationCall(
                $pool,
                $results,
                new ConversationTools(new SchemaRules(), $json),
                new CallRecordFactory(),
                new ConversationTexts(),
                $fixture->limits,
                $requests
            )
        );
    }

    private function request(int $cap = 100): ConversationRequestInterface
    {
        $request = $this->createStub(ConversationRequestInterface::class);
        $request->method('getSystem')->willReturn('Help with a draft.');
        $request->method('getMessages')->willReturn([
            ['role' => 'user', 'content' => 'Find the draft.'],
            [
                'role' => 'assistant',
                'content' => '',
                'tool_calls' => [['id' => 'earlier', 'name' => 'look_up', 'input' => (object) ['key' => 'draft']]],
                'continuation' => ['provider' => 'test_provider', 'data' => ['signature' => str_repeat('s', 120)]],
            ],
            [
                'role' => 'tool',
                'results' => [
                    ['tool_call_id' => 'earlier', 'name' => 'look_up', 'content' => 'found', 'is_error' => false],
                ],
            ],
        ]);
        $request->method('getTools')->willReturn([
            [
                'name' => 'look_up',
                'description' => 'Find by key.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => ['key' => ['type' => 'string']],
                    'required' => ['key'],
                ],
            ],
        ]);
        $request->method('getMaxOutputTokens')->willReturn($cap);

        return $request;
    }

    /**
     * @param Outcome $outcome
     * @param list<array{id:string,name:string,input:\stdClass}> $calls
     * @param string $stop
     * @param UsageInterface $usage
     * @param string $reason
     * @return ConversationResultInterface
     */
    private function reply(
        Outcome $outcome,
        array $calls,
        string $stop,
        UsageInterface $usage,
        string $reason = ''
    ): ConversationResultInterface {
        $result = $this->createStub(ConversationResultInterface::class);
        $result->method('getOutcome')->willReturn($outcome);
        $result->method('getToolCalls')->willReturn($calls);
        $result->method('getStopReason')->willReturn($stop);
        $result->method('getUsage')->willReturn($usage);
        $result->method('getReason')->willReturn($reason);
        $result->method('getProvider')->willReturn('test_provider');
        $result->method('getModel')->willReturn('test-model');

        return $result;
    }

    private function price(MakerFixture $fixture): void
    {
        $fixture->money->settings->budgetNano = 1000000;
        $fixture->money->prices->price('test_provider', 'test-model', 1000, 2000, PriceSource::Catalogue);
    }
}
