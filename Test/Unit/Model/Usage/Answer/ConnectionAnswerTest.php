<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\ProviderPresentationsInterface;
use Hryvinskyi\Llm\Api\ProviderStatusInterface;
use Hryvinskyi\Llm\Model\Data\ProviderStatus;
use Hryvinskyi\Llm\Model\Health\ProviderHealthInterface;
use Hryvinskyi\Llm\Model\Health\ProviderHealthView;
use Hryvinskyi\Llm\Model\Usage\Answer\ConnectionAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UtcTimes;
use Hryvinskyi\Llm\Model\Usage\LastCall;
use Hryvinskyi\Llm\Model\Usage\ProviderActivityInterface;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\ModuleSettings;
use PHPUnit\Framework\TestCase;

/**
 * The connection block names the selected provider with its icon, whether a call could be built, since when
 * the provider refused its key and its newest request
 */
class ConnectionAnswerTest extends TestCase
{
    use DeclaresTestProviders;

    public function testTheConnectionPrefersWritingAndUsesTheConversationProviderWhenItIsTheOnlyDefault(): void
    {
        $connection = $this->answer(
            'test_writer',
            new ProviderStatus(true, 'https://writer.test.example', 'https://writer.test.example'),
            null,
            new LastCall('2026-11-15 09:58:00', Outcome::Answered),
            'test_both'
        )->now();

        self::assertSame(
            [
                'provider' => ['code' => 'test_writer', 'label' => 'Test writer', 'icon' => 'bolt'],
                'enabled' => true,
                'usable' => true,
                'refusal' => null,
                'refusedSince' => null,
                'lastCall' => ['at' => '2026-11-15T09:58:00Z', 'outcome' => 'answered'],
            ],
            $connection
        );

        $connection = $this->answer(
            '',
            new ProviderStatus(true, 'https://both.test.example', 'https://both.test.example'),
            null,
            null,
            'test_both'
        )->now();

        self::assertSame(['code' => 'test_both', 'label' => 'Test both', 'icon' => 'bolt'], $connection['provider']);
        self::assertTrue($connection['usable']);
    }

    public function testARefusedKeyIsNamedWithTheFirstRefusal(): void
    {
        $connection = $this->answer(
            'test_writer',
            new ProviderStatus(true, '', '', ConnectionRefusal::CredentialRefused),
            new \DateTimeImmutable('2026-11-15T13:40:00Z'),
            new LastCall('2026-11-15 13:40:00', Outcome::Failed)
        )->now();

        self::assertFalse($connection['usable']);
        self::assertSame('credential_refused', $connection['refusal']);
        self::assertSame('2026-11-15T13:40:00Z', $connection['refusedSince']);
        self::assertSame(['at' => '2026-11-15T13:40:00Z', 'outcome' => 'failed'], $connection['lastCall']);
    }

    public function testWithoutEitherDefaultProviderThePageIsNotSetUp(): void
    {
        $connection = $this->answer('', new ProviderStatus(false, '', ''), null, null)->now();

        self::assertNull($connection['provider']);
        self::assertFalse($connection['usable']);
        self::assertNull($connection['lastCall']);
    }

    /**
     * The connection block over the configured providers, the selected provider's status, health and newest request
     *
     * @param string $writer
     * @param ProviderStatus $status
     * @param \DateTimeImmutable|null $refusedSince
     * @param LastCall|null $lastCall
     * @param string $conversation
     * @return ConnectionAnswer
     */
    private function answer(
        string $writer,
        ProviderStatus $status,
        ?\DateTimeImmutable $refusedSince,
        ?LastCall $lastCall,
        string $conversation = ''
    ): ConnectionAnswer {
        $presentation = $this->createStub(ProviderPresentationInterface::class);
        $presentation->method('getIcon')->willReturn('bolt');
        $presentations = $this->createStub(ProviderPresentationsInterface::class);
        $presentations->method('of')->willReturn($presentation);
        $statuses = $this->createStub(ProviderStatusInterface::class);
        $statuses->method('of')->willReturn($status);
        $health = $this->createStub(ProviderHealthInterface::class);
        $health->method('refusedSince')->willReturn($refusedSince);
        $activity = $this->createStub(ProviderActivityInterface::class);
        $activity->method('lastCall')->willReturn($lastCall);

        return new ConnectionAnswer(
            new ModuleSettings(true, ['writing' => $writer, 'conversation' => $conversation]),
            self::testProviders(),
            $presentations,
            $statuses,
            new ProviderHealthView($health, self::testProviders()),
            $activity,
            new UtcTimes()
        );
    }
}
