<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Usage;

use Hryvinskyi\Llm\Model\Usage\Answer\UsageIslandFactoryAdapter;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageIslandFactoryInterface;
use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Integration\Wizard\AsksAsTheWizard;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The Usage page rendered by the real admin: one island `ai-usage` whose printed configuration holds the endpoints'
 * addresses, whether the user may switch features, the setup wizard's address and the page's phrases, with no raw `<`
 * in it; a role with the usage rule only gets no switches and no wizard links
 *
 * The parent class adds the access tests for the usage rule. The island's built script is not run here: the page is
 * checked for what it prints.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class UsagePageTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;

    private const PAGE = 'backend/hryvinskyi_llm/usage/index';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::usage';

    /**
     * @var string
     */
    protected $uri = self::PAGE;

    /**
     * @var string
     */
    protected $httpMethod = HttpRequest::METHOD_GET;

    /**
     * Declare the test providers once the admin is signed in
     *
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->declareTestProviders();
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->forgetTestProviders();
        parent::tearDown();
    }

    public function testTheIslandFactoryResolvesToItsAdapter(): void
    {
        self::assertInstanceOf(UsageIslandFactoryAdapter::class, $this->service(UsageIslandFactoryInterface::class));
    }

    public function testThePagePrintsTheIslandWithItsAddressesSwitchRightWizardAndPhrases(): void
    {
        $this->follow(self::PAGE);
        $body = (string) $this->httpResponse()->getBody();
        self::assertSame(200, $this->httpResponse()->getHttpResponseCode(), $body);

        $printed = $this->printedConfig($body);
        self::assertStringNotContainsString('<', $printed, 'The configuration is printed with < escaped.');
        $document = json_decode($printed, true, 512, JSON_THROW_ON_ERROR);
        $page = $this->at($document, 'page');
        self::assertIsArray($page);
        self::assertSame(['endpoints', 'canSwitchFeatures', 'wizard', 'phrases'], array_keys($page));
        foreach (['summary', 'calls', 'call', 'feature'] as $endpoint) {
            $address = $this->at($page, 'endpoints', $endpoint);
            self::assertIsString($address);
            self::assertStringContainsString('/hryvinskyi_llm/usage/' . $endpoint . '/', $address);
        }
        self::assertTrue($this->at($page, 'canSwitchFeatures'));
        $limits = $this->at($page, 'wizard', 'limits');
        self::assertIsString($limits);
        self::assertStringContainsString('/hryvinskyi_setup_wizard/wizard/index/id/ai_models/', $limits);
        self::assertSame('Raise the budget', $this->at($page, 'phrases', 'usage.attention.budget_used_up.action'));
        self::assertStringContainsString('Hryvinskyi_Llm/js/usage/usage.js', $body);
    }

    public function testARoleWithTheUsageRuleOnlyGetsNoSwitchesAndNoWizardLinks(): void
    {
        $this->denyRules(['Hryvinskyi_Llm::setup']);
        $this->follow(self::PAGE);
        self::assertSame(200, $this->httpResponse()->getHttpResponseCode());

        $printed = $this->printedConfig((string) $this->httpResponse()->getBody());
        $page = $this->at(json_decode($printed, true, 512, JSON_THROW_ON_ERROR), 'page');
        self::assertFalse($this->at($page, 'canSwitchFeatures'));
        self::assertNull($this->at($page, 'wizard'));
    }

    public function testARoleWithoutTheUsageRuleIsDenied(): void
    {
        $this->denyRules(['Hryvinskyi_Llm::usage']);
        $this->follow(self::PAGE);

        self::assertSame(403, $this->httpResponse()->getHttpResponseCode());
        self::assertStringNotContainsString('ai-usage-config', (string) $this->httpResponse()->getBody());
    }

    /**
     * The island's configuration as the page printed it, before any entity in it was decoded
     *
     * @param string $body
     * @return string
     */
    private function printedConfig(string $body): string
    {
        $found = preg_match_all(
            '#<div data-role="ai-usage"[^>]*>.*?<script type="application/json" data-role="ai-usage-config">(.*?)'
            . '</script>#s',
            $body,
            $matches
        );
        self::assertSame(1, $found, 'The page prints the island once.');

        return $matches[1][0];
    }
}
