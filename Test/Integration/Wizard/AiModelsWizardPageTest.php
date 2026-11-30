<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Test\Integration\DeclaresTestProviders;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * The AI models wizard's page, rendered by the real admin through the wizard package's route: its configuration
 * carries the step plug-in and its import, every phrase the plug-in asks for, and the connection item's slice, which
 * offers the writing providers and says whether a key is set without any character of it
 *
 * The parent class adds the access tests for the setup's access rule. The plug-in's built file is not run here: the
 * page is checked for what it asks for.
 */
#[AppArea('adminhtml'), AppIsolation(true), DbIsolation(true)]
class AiModelsWizardPageTest extends AbstractBackendController
{
    use AsksAsTheWizard;
    use DeclaresTestProviders;

    private const PAGE = 'backend/hryvinskyi_setup_wizard/wizard/index/id/ai_models';
    private const PHRASES = __DIR__ . '/../../_contract/ai-wizard-phrases.json';
    private const KEY = 'sk-test-wizard-page-7c2d';

    /**
     * @var string
     */
    protected $resource = 'Hryvinskyi_Llm::setup';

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

    #[
        Config('hryvinskyi_llm/writing/provider', 'test_provider'),
        Config('hryvinskyi_llm/provider_test_provider/credential', self::KEY),
    ]
    public function testThePageCarriesThePlugInEveryPhraseAndTheConnection(): void
    {
        $xpath = $this->page();
        $config = $this->config($xpath);

        self::assertSame('ai_models', $this->at($config, 'wizard', 'id'));
        self::assertSame('Set up AI Models', $this->at($config, 'wizard', 'title'));
        self::assertSame([['id' => 'ai_models', 'module' => '@hryvinskyi/llm-ai-wizard']], $config['plugins'] ?? null);
        self::assertStringContainsString(
            '/Hryvinskyi_Llm/js/ai-wizard/plugin.js',
            $this->imports($xpath)['@hryvinskyi/llm-ai-wizard'] ?? ''
        );

        $phrases = $config['phrases'] ?? null;
        self::assertIsArray($phrases);
        $own = array_filter(
            $phrases,
            static fn (mixed $text, int|string $key): bool => str_starts_with((string) $key, 'llm.wizard.'),
            ARRAY_FILTER_USE_BOTH
        );
        $keys = array_keys($own);
        sort($keys);
        self::assertSame($this->phraseKeys(), $keys);
        foreach ($own as $key => $text) {
            self::assertIsString($text, (string) $key);
            self::assertNotSame('', trim($text), (string) $key);
        }

        $connection = $this->at($config, 'state', 'items', 'connection');
        self::assertIsArray($connection);
        $providers = $connection['providers'] ?? null;
        self::assertIsArray($providers);
        self::assertSame(['test_custom', 'test_provider'], array_column($providers, 'code'));
        self::assertSame(
            ['code' => 'test_provider', 'label' => 'Test provider'],
            $this->at($connection, 'current', 'provider')
        );
        $stored = array_column(array_column($providers, 'stored'), 'credentialSet');
        self::assertSame([false, true], $stored);
        self::assertStringNotContainsString(self::KEY, (string) $this->httpResponse()->getBody());
        self::assertStringNotContainsString('wizard-page-7c2d', (string) $this->httpResponse()->getBody());
    }

    public function testARoleWithoutTheSetupRuleIsDenied(): void
    {
        $this->denyRules(['Hryvinskyi_Llm::setup']);
        $this->follow(self::PAGE);

        self::assertSame(403, $this->httpResponse()->getHttpResponseCode());
        self::assertStringNotContainsString('admin-setup-wizard-config', (string) $this->httpResponse()->getBody());
    }

    /**
     * Render the wizard's page and parse it
     *
     * @return \DOMXPath
     */
    private function page(): \DOMXPath
    {
        $this->follow(self::PAGE);
        $response = $this->httpResponse();
        self::assertSame(200, $response->getHttpResponseCode(), (string) $response->getBody());
        $document = new \DOMDocument();
        $errors = libxml_use_internal_errors(true);
        $document->loadHTML((string) $response->getBody());
        libxml_clear_errors();
        libxml_use_internal_errors($errors);

        return new \DOMXPath($document);
    }

    /**
     * The page configuration the page printed
     *
     * @param \DOMXPath $xpath
     * @return array<mixed>
     */
    private function config(\DOMXPath $xpath): array
    {
        $scripts = $this->elements(
            $xpath,
            '//div[@data-role="admin-setup-wizard"]/script[@type="application/json"]'
            . '[@data-role="admin-setup-wizard-config"]'
        );
        self::assertCount(1, $scripts);
        $decoded = json_decode($scripts[0]->textContent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        self::assertIsArray($decoded['page'] ?? null);

        return $decoded['page'];
    }

    /**
     * The import map the page printed
     *
     * @param \DOMXPath $xpath
     * @return array<string, string>
     */
    private function imports(\DOMXPath $xpath): array
    {
        $maps = $this->elements($xpath, '//script[@type="importmap"]');
        self::assertCount(1, $maps);
        $map = json_decode($maps[0]->textContent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($map);
        self::assertIsArray($map['imports'] ?? null);
        $imports = [];
        foreach ($map['imports'] as $specifier => $address) {
            self::assertIsString($address);
            $imports[(string) $specifier] = $address;
        }

        return $imports;
    }

    /**
     * The elements an XPath expression selects
     *
     * @param \DOMXPath $xpath
     * @param string $expression
     * @return list<\DOMElement>
     */
    private function elements(\DOMXPath $xpath, string $expression): array
    {
        $found = [];
        $nodes = $xpath->query($expression);
        foreach ($nodes === false ? [] : $nodes as $node) {
            if ($node instanceof \DOMElement) {
                $found[] = $node;
            }
        }

        return $found;
    }

    /**
     * The phrase keys the plug-in's browser tests are built against, sorted
     *
     * @return list<string>
     */
    private function phraseKeys(): array
    {
        $json = file_get_contents(self::PHRASES);
        self::assertIsString($json);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);
        $keys = [];
        foreach (is_array($decoded['keys'] ?? null) ? $decoded['keys'] : [] as $key) {
            self::assertIsString($key);
            $keys[] = $key;
        }
        sort($keys);

        return $keys;
    }
}
