<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Data\WizardDefinitionInterface;
use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\AdminSetupWizard\Api\WizardAccessInterface;
use Hryvinskyi\AdminSetupWizard\Api\WizardDefinitionsInterface;
use Hryvinskyi\AdminSetupWizard\Model\Http\JsonAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageAccess;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageIsland;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageJson;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageLinks;
use Hryvinskyi\Llm\Model\Usage\Answer\UsagePhrases;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\TestCase;

/**
 * The island's page part holds the endpoints' addresses, whether the user may switch features, the wizard's links
 * (only for a user who may open the wizard) and the page's phrases, and no data; every answer is kept from caches, a
 * line the journal does not hold answers 404, a refused request 400
 */
class PageAndAnswerTest extends TestCase
{
    /**
     * What the last answer was given: its status code, its headers and its data
     *
     * @var array{code: int|null, headers: array<string, string>, data: mixed}
     */
    private array $answered = ['code' => null, 'headers' => [], 'data' => null];

    public function testTheIslandIsTheUsageScriptWithItsAddressesSwitchRightWizardAndPhrases(): void
    {
        $island = $this->island(true, true);
        $config = $island->getConfig();

        self::assertSame('ai-usage', $island->getName());
        self::assertSame('Hryvinskyi_Llm::js/usage/usage.js', $island->getEntry());
        self::assertSame([], $island->getImports());
        self::assertSame(
            [
                'summary' => 'https://admin.test/hryvinskyi_llm/usage/summary/key/k/',
                'calls' => 'https://admin.test/hryvinskyi_llm/usage/calls/key/k/',
                'call' => 'https://admin.test/hryvinskyi_llm/usage/call/key/k/',
                'feature' => 'https://admin.test/hryvinskyi_llm/usage/feature/key/k/',
            ],
            $config['endpoints']
        );
        self::assertTrue($config['canSwitchFeatures']);
        $wizard = 'https://admin.test/hryvinskyi_setup_wizard/wizard/index/id/ai_models/key/k/';
        self::assertSame(
            ['setup' => $wizard, 'connect' => $wizard, 'models' => $wizard, 'limits' => $wizard],
            $config['wizard']
        );
        $phrases = $config['phrases'];
        self::assertIsArray($phrases);
        self::assertSame('Raise the budget', $phrases['usage.attention.budget_used_up.action'] ?? null);
        self::assertSame('Paused until %1', $phrases['usage.state.budget_paused'] ?? null);
        foreach ($phrases as $key => $text) {
            self::assertIsString($text, (string) $key);
            self::assertNotSame('', trim($text), (string) $key);
        }
        self::assertSame(['endpoints', 'canSwitchFeatures', 'wizard', 'phrases'], array_keys($config));
    }

    public function testAUserWithoutTheSetupRuleGetsNoSwitchesAndNoWizardLinks(): void
    {
        $config = $this->island(false, false)->getConfig();

        self::assertFalse($config['canSwitchFeatures']);
        self::assertNull($config['wizard']);
    }

    public function testAnAnswerCarriesTheWorksDataAndIsNeverCached(): void
    {
        $this->answer()->answer('usageSummary', static fn (): array => ['month' => '2026-11']);

        self::assertNull($this->answered['code']);
        self::assertSame(['month' => '2026-11'], $this->answered['data']);
        self::assertSame('no-store', $this->answered['headers']['Cache-Control'] ?? null);
    }

    public function testALineTheJournalDoesNotHoldAnswers404(): void
    {
        $this->answer()->answer('usageCall', static function (): never {
            throw new NoSuchEntityException(__('No such line.'));
        });

        self::assertSame(404, $this->answered['code']);
        self::assertSame(['error' => 'not_found'], $this->answered['data']);
        self::assertSame('no-store', $this->answered['headers']['Cache-Control'] ?? null);
    }

    public function testARefusedRequestAnswers400WithItsReason(): void
    {
        $this->answer()->answer('usageCalls', static function (): never {
            throw new InvalidWizardRequestException('filter', 'A filter is "all" or "failed".');
        });

        self::assertSame(400, $this->answered['code']);
        self::assertSame(['error' => 'filter'], $this->answered['data']);
    }

    /**
     * The island for a user who may or may not switch features and open the wizard
     *
     * @param bool $maySwitch
     * @param bool $mayOpenWizard
     * @return UsageIsland
     */
    private function island(bool $maySwitch, bool $mayOpenWizard): UsageIsland
    {
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static function (?string $route = null, ?array $params = null): string {
                $path = rtrim((string) $route, '/');
                foreach ($params ?? [] as $name => $value) {
                    $path .= '/' . $name . '/' . (is_scalar($value) ? (string) $value : '');
                }

                return 'https://admin.test/' . $path . '/key/k/';
            }
        );
        $definition = $this->createStub(WizardDefinitionInterface::class);
        $definition->method('getId')->willReturn('ai_models');
        $wizards = $this->createStub(WizardDefinitionsInterface::class);
        $wizards->method('has')->willReturn(true);
        $wizards->method('get')->willReturn($definition);
        $wizardAccess = $this->createStub(WizardAccessInterface::class);
        $wizardAccess->method('isAllowed')->willReturn($mayOpenWizard);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->with('Hryvinskyi_Llm::setup')->willReturn($maySwitch);

        return new UsageIsland(
            new UsageLinks($urls, $wizards, $wizardAccess),
            new UsageAccess($authorization),
            new UsagePhrases()
        );
    }

    /**
     * The page's JSON answer over the wizard package's, with results that record what they are given
     *
     * @return UsageJson
     */
    private function answer(): UsageJson
    {
        $factory = $this->createStub(JsonFactory::class);
        $factory->method('create')->willReturnCallback(function (): Json {
            $this->answered = ['code' => null, 'headers' => [], 'data' => null];
            $json = $this->createStub(Json::class);
            $json->method('setHttpResponseCode')->willReturnCallback(function (int $status) use ($json): Json {
                $this->answered['code'] = $status;

                return $json;
            });
            $json->method('setHeader')->willReturnCallback(
                function (string $name, string $value) use ($json): Json {
                    $this->answered['headers'][$name] = $value;

                    return $json;
                }
            );
            $json->method('setData')->willReturnCallback(function (mixed $data) use ($json): Json {
                $this->answered['data'] = $data;

                return $json;
            });

            return $json;
        });

        return new UsageJson(new JsonAnswer($factory, new Logger()));
    }
}
