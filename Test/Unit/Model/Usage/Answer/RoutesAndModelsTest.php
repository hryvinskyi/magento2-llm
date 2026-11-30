<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Usage\Answer\ProviderModels;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageRoutes;
use Hryvinskyi\Llm\Model\Wizard\ConnectionLinks;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\FeaturePresentationFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each usage route names an action of this module that answers the method the page uses, and the setup wizard's link
 * to the page is built from the same route; a provider's default model is the model a call names, read through the
 * connection's own rule, and a model is the default one, the stronger one, or neither
 */
class RoutesAndModelsTest extends TestCase
{
    use BuildsUsageFeatures;
    use DeclaresTestProviders;

    /**
     * @return array<string, array{0: string, 1: class-string}>
     */
    public static function routes(): array
    {
        return [
            'page' => [UsageRoutes::PAGE, HttpGetActionInterface::class],
            'summary' => [UsageRoutes::SUMMARY, HttpGetActionInterface::class],
            'calls' => [UsageRoutes::CALLS, HttpGetActionInterface::class],
            'call' => [UsageRoutes::CALL, HttpGetActionInterface::class],
            'feature' => [UsageRoutes::FEATURE, HttpPostActionInterface::class],
        ];
    }

    /**
     * @param string $route
     * @param class-string $method
     */
    #[DataProvider('routes')]
    public function testEachRouteNamesAnActionOfThisModuleForItsMethod(string $route, string $method): void
    {
        [$front, $controller, $action] = explode('/', $route);
        $class = 'Hryvinskyi\\Llm\\Controller\\Adminhtml\\' . ucfirst($controller) . '\\' . ucfirst($action);

        self::assertSame('hryvinskyi_llm', $front);
        self::assertTrue(class_exists($class), $class);
        self::assertTrue(is_subclass_of($class, $method), $class);
    }

    public function testTheWizardsLinkToThePageIsBuiltFromThePagesRoute(): void
    {
        $urls = $this->createMock(UrlInterface::class);
        $urls->expects(self::once())->method('getUrl')->with(UsageRoutes::PAGE)->willReturn('https://admin.test/u/');
        $features = self::usageFeatures();

        $links = new ConnectionLinks(
            $urls,
            $features,
            new FeaturePresentations($features, new FeaturePresentationFactory(), new Logger())
        );

        self::assertSame('https://admin.test/u/', $links->usage());
    }

    public function testTheDefaultModelIsTheModelACallNamesAndAProviderNobodyDeclaresHasNone(): void
    {
        $settings = new ProviderSettings();
        $models = $this->models($settings);
        self::assertSame('writer-model', $models->defaultModel('test_writer'));
        self::assertSame('', $models->defaultModel('gone_provider'));

        $settings->set('test_writer', 'sk-test', '', 'set-model');
        self::assertSame('set-model', $models->defaultModel('test_writer'));
    }

    public function testAModelIsTheDefaultTheStrongerOrNeither(): void
    {
        $models = $this->models((new ProviderSettings())->setStrongModel('test_writer', 'writer-large'));

        self::assertSame(ModelTier::Default, $models->tierOf('test_writer', 'writer-model'));
        self::assertSame(ModelTier::Stronger, $models->tierOf('test_writer', 'writer-large'));
        self::assertNull($models->tierOf('test_writer', 'someone-elses-model'));
        self::assertNull($models->tierOf('test_writer', ''));
    }

    /**
     * The provider models over the test providers and settings
     *
     * @param ProviderSettings $settings
     * @return ProviderModels
     */
    private function models(ProviderSettings $settings): ProviderModels
    {
        return new ProviderModels(self::testProviders(), $settings, new EffectiveModel($settings));
    }
}
