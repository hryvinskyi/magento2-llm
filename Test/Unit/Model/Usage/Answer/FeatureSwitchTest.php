<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Api\FeatureStateReaderInterface;
use Hryvinskyi\Llm\Model\Data\FeatureStateValue;
use Hryvinskyi\Llm\Model\Feature\FeatureSetting;
use Hryvinskyi\Llm\Model\Feature\FeatureSettingRules;
use Hryvinskyi\Llm\Model\Provider\ProviderEligibility;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureStateAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureSwitch;
use Hryvinskyi\Llm\Model\Usage\Answer\UtcTimes;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\FeatureSettingRepository;
use PHPUnit\Framework\TestCase;

/**
 * Switching a feature from the Usage page changes only whether it is on, keeps every other field as stored, is safe to
 * repeat, and answers the state the feature is in afterwards; a setting the rules refuse is refused with their reason
 */
class FeatureSwitchTest extends TestCase
{
    use DeclaresTestProviders;

    /**
     * @var FeatureSettingRepository
     */
    private FeatureSettingRepository $settings;

    protected function setUp(): void
    {
        $this->settings = new FeatureSettingRepository(
            self::testFeatures(),
            new FeatureSettingRules(self::testFeatures(), new ProviderEligibility(self::testProviders()))
        );
    }

    public function testSwitchingOffKeepsThePinTheTierAndTheLimitAndAnswersTheStateAfter(): void
    {
        $this->settings->plant(
            new FeatureSetting('test_write', true, 'test_both', 'both-large', 12, ModelTier::Stronger)
        );
        $until = new \DateTimeImmutable('2026-12-01T00:00:00Z');

        $first = $this->switch(new FeatureStateValue(FeatureState::FeatureOff))->switch('test_write', false);
        $again = $this->switch(new FeatureStateValue(FeatureState::FeatureOff))->switch('test_write', false);

        $stored = $this->settings->get('test_write');
        self::assertFalse($stored->isEnabled());
        self::assertSame('test_both', $stored->getProviderCode());
        self::assertSame('both-large', $stored->getModel());
        self::assertSame(12, $stored->getDailyLimit());
        self::assertSame(ModelTier::Stronger, $stored->getTier());
        $expected = [
            'key' => 'test_write',
            'enabled' => false,
            'state' => ['state' => 'feature_off', 'since' => null, 'until' => null],
        ];
        self::assertSame($expected, $first);
        self::assertSame($expected, $again);

        $paused = $this->switch(new FeatureStateValue(FeatureState::BudgetPaused, null, $until))
            ->switch('test_write', true);
        self::assertSame(
            ['state' => 'budget_paused', 'since' => null, 'until' => '2026-12-01T00:00:00Z'],
            $paused['state']
        );
    }

    public function testASettingTheRulesRefuseIsRefusedWithTheirReason(): void
    {
        $this->settings->plant(new FeatureSetting('test_decide', false, 'gone_provider'));

        try {
            $this->switch(new FeatureStateValue(FeatureState::Available))->switch('test_decide', true);
            self::fail('A setting the rules refuse was saved.');
        } catch (InvalidWizardRequestException $refusal) {
            self::assertSame('provider', $refusal->getReason());
        }
        self::assertFalse($this->settings->get('test_decide')->isEnabled());
    }

    public function testAKeyNoFeatureIsRegisteredUnderIsRefused(): void
    {
        $this->expectException(InvalidWizardRequestException::class);

        $this->switch(new FeatureStateValue(FeatureState::Available))->switch('nobody_registers_this', true);
    }

    /**
     * The switch over a state reader that answers the state given
     *
     * @param FeatureStateValue $after
     * @return FeatureSwitch
     */
    private function switch(FeatureStateValue $after): FeatureSwitch
    {
        $states = $this->createStub(FeatureStateReaderInterface::class);
        $states->method('of')->willReturn($after);

        return new FeatureSwitch(
            $this->settings,
            new FeatureSettingFactory(),
            $states,
            new FeatureStateAnswer(new UtcTimes())
        );
    }
}
