<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureSampleInterface;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\FeaturePresentationFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What a feature declares about how it is shown, the fallback for what it leaves out, and the declarations that
 * are refused when the feature is built
 */
class FeaturePresentationsTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var Logger
     */
    private Logger $logger;

    protected function setUp(): void
    {
        $this->logger = new Logger();
    }

    public function testAFeatureThatDeclaresNothingReadsAsTheFallback(): void
    {
        $presentation = $this->presentations(
            new Feature('plain', 'Plain', 'writing', 'Acme_Plain', 'A product name leaves the store.')
        )->of('plain');

        self::assertSame('Acme_Plain', $presentation->getModuleLabel());
        self::assertSame('extension', $presentation->getIcon());
        self::assertSame('A product name leaves the store.', $presentation->getDescription());
        self::assertSame([], $presentation->getPlaces());
        self::assertSame(FeatureTrigger::Button, $presentation->getTrigger());
        self::assertSame(0, $presentation->getTypicalInputTokens());
        self::assertSame(0, $presentation->getTypicalOutputTokens());
        self::assertSame('', $presentation->getResultNote());
        self::assertNull($presentation->getTryLink());
        self::assertSame('', $presentation->getSampleInput());
    }

    public function testAFeatureBuiltAnotherWayReadsAsTheFallback(): void
    {
        $foreign = new class implements FeatureInterface {
            public function getKey(): string
            {
                return 'foreign';
            }

            public function getLabel(): string
            {
                return 'Foreign';
            }

            public function getAbility(): Ability
            {
                return Ability::Decision;
            }

            public function getModuleName(): string
            {
                return 'Acme_Foreign';
            }

            public function getDisclosure(): string
            {
                return 'A cookie name leaves the store.';
            }

            public function getDefaultDailyLimit(): int
            {
                return 10;
            }
        };

        $presentation = $this->presentations($foreign)->of('foreign');

        self::assertSame('Acme_Foreign', $presentation->getModuleLabel());
        self::assertSame('extension', $presentation->getIcon());
        self::assertSame('A cookie name leaves the store.', $presentation->getDescription());
        self::assertSame(FeatureTrigger::Button, $presentation->getTrigger());
        self::assertNull($presentation->getTryLink());
    }

    public function testEveryDeclaredPartComesBackAsDeclared(): void
    {
        $sample = new class implements FeatureSampleInterface {
            public function sampleInput(): string
            {
                return 'Name: _ga. Script host: www.example.com.';
            }
        };
        $feature = new Feature(
            'described',
            'Described',
            'writing',
            'Acme_Described',
            'A cookie name leaves the store.',
            50,
            'Acme Consent',
            'auto_awesome',
            'Writes the purpose of a cookie.',
            ['first' => 'Cookie form', 'second' => 'Setup wizard'],
            'background',
            180,
            60,
            'Shown in the form; saved only when the form is saved',
            'acme_consent/tracker/edit',
            'Open a cookie',
            $sample
        );

        $presentation = $this->presentations($feature)->of('described');

        self::assertSame('Acme Consent', $presentation->getModuleLabel());
        self::assertSame('auto_awesome', $presentation->getIcon());
        self::assertSame('Writes the purpose of a cookie.', $presentation->getDescription());
        self::assertSame(['Cookie form', 'Setup wizard'], $presentation->getPlaces());
        self::assertSame(FeatureTrigger::Background, $presentation->getTrigger());
        self::assertSame(180, $presentation->getTypicalInputTokens());
        self::assertSame(60, $presentation->getTypicalOutputTokens());
        self::assertSame('Shown in the form; saved only when the form is saved', $presentation->getResultNote());
        $tryLink = $presentation->getTryLink();
        self::assertNotNull($tryLink);
        self::assertSame('acme_consent/tracker/edit', $tryLink->getRoute());
        self::assertSame('Open a cookie', $tryLink->getLabel());
        self::assertSame('Name: _ga. Script host: www.example.com.', $presentation->getSampleInput());
    }

    public function testABlankModuleLabelOrDescriptionFallsBack(): void
    {
        $feature = new Feature('blank', 'Blank', 'writing', 'Acme_Blank', 'What leaves.', 5, '  ', '', ' ');

        $presentation = $this->presentations($feature)->of('blank');

        self::assertSame('Acme_Blank', $presentation->getModuleLabel());
        self::assertSame('What leaves.', $presentation->getDescription());
        self::assertSame('extension', $presentation->getIcon());
    }

    public function testASampleThatFailsGivesNoSampleAndIsLoggedWithoutItsMessage(): void
    {
        $sample = new class implements FeatureSampleInterface {
            public function sampleInput(): string
            {
                throw new \RuntimeException('Customer jane@example.com could not be read.');
            }
        };
        $feature = new Feature(
            'failing',
            'Failing',
            'writing',
            'Acme_Failing',
            'What leaves.',
            sample: $sample
        );

        $presentation = $this->presentations($feature)->of('failing');

        self::assertSame('', $presentation->getSampleInput());
        self::assertCount(1, $this->logger->lines);
        self::assertStringContainsString('"feature":"failing"', $this->logger->lines[0]);
        self::assertStringNotContainsString('jane@example.com', $this->logger->lines[0]);
    }

    public function testAnUnregisteredKeyIsRefusedLikeTheRegistryRefusesIt(): void
    {
        $this->expectException(UnknownFeatureException::class);

        $this->presentations()->of('nobody_registers_this');
    }

    /**
     * @param string $reason
     * @param \Closure(): Feature $build
     */
    #[DataProvider('refusedDeclarations')]
    public function testADeclarationThatBreaksARuleIsRefusedWhenTheFeatureIsBuilt(string $reason, \Closure $build): void
    {
        self::assertDeclarationRefused($reason, $build);
    }

    /**
     * @return array<string, array{0: string, 1: \Closure(): Feature}>
     */
    public static function refusedDeclarations(): array
    {
        $feature = static fn (
            string $icon = '',
            array $places = [],
            string $trigger = 'button',
            int $inputTokens = 0,
            int $outputTokens = 0,
            string $tryRoute = '',
            string $tryLabel = ''
        ): \Closure => static fn (): Feature => new Feature(
            'refused',
            'Refused',
            'writing',
            'Acme_Refused',
            'What leaves.',
            icon: $icon,
            places: $places,
            trigger: $trigger,
            typicalInputTokens: $inputTokens,
            typicalOutputTokens: $outputTokens,
            tryRoute: $tryRoute,
            tryLabel: $tryLabel
        );

        return [
            'an icon with a space' => [InvalidDeclarationException::REASON_ICON, $feature(icon: 'auto awesome')],
            'an icon in capitals' => [InvalidDeclarationException::REASON_ICON, $feature(icon: 'Cloud')],
            'a route of two parts' => [
                InvalidDeclarationException::REASON_ROUTE,
                $feature(tryRoute: 'acme/tracker', tryLabel: 'Open'),
            ],
            'a route with a query' => [
                InvalidDeclarationException::REASON_ROUTE,
                $feature(tryRoute: 'acme/tracker/edit?id=1', tryLabel: 'Open'),
            ],
            'a route without its label' => [
                InvalidDeclarationException::REASON_ROUTE,
                $feature(tryRoute: 'acme/tracker/edit'),
            ],
            'a label without its route' => [InvalidDeclarationException::REASON_ROUTE, $feature(tryLabel: 'Open')],
            'negative input tokens' => [InvalidDeclarationException::REASON_TOKENS, $feature(inputTokens: -1)],
            'negative output tokens' => [InvalidDeclarationException::REASON_TOKENS, $feature(outputTokens: -1)],
            'an unknown trigger' => [InvalidDeclarationException::REASON_TRIGGER, $feature(trigger: 'cron')],
            'a blank place' => [InvalidDeclarationException::REASON_PLACES, $feature(places: ['Cookie form', ' '])],
            'a place that is no phrase' => [InvalidDeclarationException::REASON_PLACES, $feature(places: [3])],
        ];
    }

    /**
     * The presentations of a registry holding the given features
     *
     * @param FeatureInterface ...$features
     * @return FeaturePresentations
     */
    private function presentations(FeatureInterface ...$features): FeaturePresentations
    {
        $registered = [];
        foreach ($features as $feature) {
            $registered[$feature->getKey()] = $feature;
        }

        return new FeaturePresentations(
            new FeatureRegistry($registered),
            new FeaturePresentationFactory(),
            $this->logger
        );
    }
}
