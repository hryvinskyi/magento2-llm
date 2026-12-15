<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The settings of the AI models wizard's limits step saved through the wizard package's save endpoint: each lands on
 * the configuration path the configuration page's own field stores it under, through that field's save rule, and an
 * empty budget is stored as no budget
 *
 * A budget that is not an amount, or a choice the field does not offer, refuses the whole request with 400 before
 * anything is written. The budget field's save rule reads the same amounts the wizard's pattern lets through, so no
 * value passes the wizard's checks only to be refused by the save rule. The parent class adds the access tests of the
 * save endpoint for the setup's access rule.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class LimitsSettingsTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;

    private const SAVE = 'backend/hryvinskyi_setup_wizard/wizard/save/id/ai_models';
    private const LIMITS = 'hryvinskyi_llm/limits/';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::setup';

    /**
     * @var string
     */
    protected $uri = self::SAVE;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_POST;

    /**
     * Send requests the way the browser does, the parent's access tests included
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->askAsTheBrowser(HttpRequest::METHOD_POST, ['changes' => []]);
    }

    /**
     * Read the configuration again, so no later test reads a value of this one
     *
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->service(ReinitableConfigInterface::class)->reinit();
        parent::tearDown();
    }

    public function testEveryLimitLandsOnTheConfigurationPathOfItsField(): void
    {
        $answer = $this->post(self::SAVE, ['changes' => [
            $this->set('monthly_budget', ' 12.50 '),
            $this->set('at_limit', 'warn'),
            $this->set('warn_80', false),
            $this->set('max_output_tokens', '800'),
            $this->set('timeout', '60'),
        ]]);

        self::assertIsArray($answer['results'] ?? null);
        self::assertSame(
            array_fill(0, 5, 'saved'),
            array_column($answer['results'], 'status'),
            (string) json_encode($answer['results'])
        );
        self::assertSame(
            [
                'monthly_budget' => '12.50',
                'at_limit' => 'warn',
                'warn_80' => '0',
                'max_output_tokens' => '800',
                'timeout' => '60',
            ],
            $this->stored(['monthly_budget', 'at_limit', 'warn_80', 'max_output_tokens', 'timeout'])
        );
    }

    public function testTheWizardCanSaveALongerAnswerForToolCalls(): void
    {
        $answer = $this->post(self::SAVE, ['changes' => [$this->set('max_output_tokens', '4096')]]);

        self::assertSame('saved', $this->at($answer, 'results', 0, 'status'));
        self::assertSame(['max_output_tokens' => '4096'], $this->stored(['max_output_tokens']));
    }

    public function testAnEmptyBudgetIsStoredAsNoBudget(): void
    {
        $this->post(self::SAVE, ['changes' => [$this->set('monthly_budget', '5')]]);
        self::assertSame(['monthly_budget' => '5'], $this->stored(['monthly_budget']));

        $answer = $this->post(self::SAVE, ['changes' => [$this->set('monthly_budget', '')]]);

        self::assertSame('saved', $this->at($answer, 'results', 0, 'status'));
        self::assertContains($this->stored(['monthly_budget'])['monthly_budget'], [null, '']);
    }

    public function testABudgetThatIsNotAnAmountOrAChoiceNotOfferedRefusesTheRequestAndWritesNothing(): void
    {
        $paths = ['monthly_budget', 'at_limit', 'timeout'];
        $before = $this->stored($paths);

        foreach (['fifty', '1,5', '-1', '10000000', '0.001'] as $budget) {
            self::assertSame(
                ['error' => 'invalid_value'],
                $this->post(self::SAVE, ['changes' => [
                    $this->set('at_limit', 'warn'),
                    $this->set('monthly_budget', $budget),
                ]], 400),
                $budget
            );
        }
        self::assertSame(
            ['error' => 'invalid_value'],
            $this->post(self::SAVE, ['changes' => [$this->set('timeout', '45')]], 400)
        );

        self::assertSame($before, $this->stored($paths));
    }

    /**
     * A `set` change of the save body at the default scope
     *
     * @param string $key
     * @param mixed $value
     * @return array<string, mixed>
     */
    private function set(string $key, mixed $value): array
    {
        return ['scope' => 'default', 'key' => $key, 'op' => 'set', 'value' => $value];
    }

    /**
     * The values the store reads now at the default scope, by field below the limits group
     *
     * @param list<string> $fields
     * @return array<string, mixed>
     */
    private function stored(array $fields): array
    {
        $this->service(ReinitableConfigInterface::class)->reinit();
        $config = $this->service(ScopeConfigInterface::class);
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $config->getValue(self::LIMITS . $field);
        }

        return $values;
    }
}
