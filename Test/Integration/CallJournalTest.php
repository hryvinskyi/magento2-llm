<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Model\ResourceModel\Call as CallResource;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\TestCase;

/**
 * A call told to the listener pool the makers use becomes one journal line, with the texts the setting allows.
 * Every line is written inside the test's transaction and rolled back.
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class CallJournalTest extends TestCase
{
    use DeclaresTestProviders;

    private const CREDENTIAL = 'sk-test-credential-5e1f';

    protected function setUp(): void
    {
        $this->declareTestProviders();
        $this->connection()->delete($this->table());
    }

    protected function tearDown(): void
    {
        $this->forgetTestProviders();
    }

    public function testALineIsWrittenWithBothTextsByDefault(): void
    {
        $before = gmdate('Y-m-d H:i:s', time() - 5);

        $this->notify(Outcome::Answered);

        $line = $this->onlyLine();
        self::assertSame('test_feature', $line[CallResource::FEATURE_KEY]);
        self::assertSame('writing', $line[CallResource::ABILITY]);
        self::assertSame('test_provider', $line[CallResource::PROVIDER_CODE]);
        self::assertSame('test-model', $line[CallResource::MODEL]);
        self::assertSame('answered', $line[CallResource::OUTCOME]);
        self::assertSame('', $line[CallResource::REASON]);
        self::assertSame('1', self::scalar($line[CallResource::IS_ESTIMATED]));
        self::assertSame('2', self::scalar($line[CallResource::REQUESTS]));
        self::assertSame('120', self::scalar($line[CallResource::INPUT_TOKENS]));
        self::assertSame('40', self::scalar($line[CallResource::OUTPUT_TOKENS]));
        self::assertSame('1500', self::scalar($line[CallResource::DURATION_MS]));
        self::assertSame('What was asked.', $line[CallResource::REQUEST_TEXT]);
        self::assertSame('What was answered.', $line[CallResource::ANSWER_TEXT]);
        self::assertGreaterThanOrEqual($before, $line[CallResource::CREATED_AT], 'The line is not stamped in UTC.');
        self::assertLessThanOrEqual(gmdate('Y-m-d H:i:s', time() + 5), $line[CallResource::CREATED_AT]);
    }

    #[Config('hryvinskyi_llm/journal/keep_texts', 0)]
    public function testNoTextIsKeptWhenTheMerchantSwitchesThatOff(): void
    {
        $this->notify(Outcome::Answered);

        $line = $this->onlyLine();
        self::assertNull($line[CallResource::REQUEST_TEXT]);
        self::assertNull($line[CallResource::ANSWER_TEXT]);
    }

    #[Config('hryvinskyi_llm/journal/keep_texts', 1)]
    public function testBothTextsOfAnAnsweredCallAreKeptWhenTheSettingIsOn(): void
    {
        $this->notify(Outcome::Answered);

        $line = $this->onlyLine();
        self::assertSame('What was asked.', $line[CallResource::REQUEST_TEXT]);
        self::assertSame('What was answered.', $line[CallResource::ANSWER_TEXT]);
    }

    #[Config('hryvinskyi_llm/journal/keep_texts', 1)]
    public function testTheAnswerTextOfAMalformedCallIsNotKeptEvenThen(): void
    {
        $this->notify(Outcome::Malformed, 'test_code');

        $line = $this->onlyLine();
        self::assertSame('What was asked.', $line[CallResource::REQUEST_TEXT]);
        self::assertNull($line[CallResource::ANSWER_TEXT]);
        self::assertSame('malformed', $line[CallResource::OUTCOME]);
        self::assertSame('test_code', $line[CallResource::REASON]);
    }

    #[
        Config('hryvinskyi_llm/journal/keep_texts', 1),
        Config('hryvinskyi_llm/provider_test_decider/credential', self::CREDENTIAL),
    ]
    public function testAStoredCredentialNeverReachesTheJournal(): void
    {
        $this->notify(Outcome::Answered, '', 'Asked with ' . self::CREDENTIAL . '.');

        self::assertSame('Asked with [redacted].', $this->onlyLine()[CallResource::REQUEST_TEXT]);
    }

    /**
     * A column's value as text
     *
     * @param mixed $value
     * @return string
     */
    private static function scalar(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Tell the pool of a call, the way a maker does
     *
     * @param Outcome $outcome
     * @param string $reason
     * @param string $requestText
     * @return void
     */
    private function notify(Outcome $outcome, string $reason = '', string $requestText = 'What was asked.'): void
    {
        $this->service(CallListeners::class)->notify($this->service(CallRecordFactoryInterface::class)->create(
            'test_feature',
            Ability::Writing,
            $outcome,
            $this->service(UsageFactoryInterface::class)->create(120, 40, 2),
            1500,
            'test_provider',
            'test-model',
            $reason,
            true,
            $requestText,
            'What was answered.'
        ));
    }

    /**
     * The one journal line of the test
     *
     * @return array<mixed>
     */
    private function onlyLine(): array
    {
        $rows = $this->connection()->fetchAll($this->connection()->select()->from($this->table()));
        self::assertCount(1, $rows, 'Expected exactly one journal line.');
        $row = $rows[0] ?? null;
        if (!is_array($row)) {
            self::fail('The journal line cannot be read.');
        }

        return $row;
    }

    /**
     * The journal's connection
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        $connection = $this->service(CallResource::class)->getConnection();
        if (!$connection instanceof AdapterInterface) {
            self::fail('The journal table cannot be reached.');
        }

        return $connection;
    }

    /**
     * The journal's table
     *
     * @return string
     */
    private function table(): string
    {
        return $this->service(CallResource::class)->getMainTable();
    }
}
