<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Provider;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Provider\PresentationDeclaration;
use Hryvinskyi\Llm\Model\Provider\ProviderPresentations;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderPresentationFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A provider's presentation is read from its item of the provider registry, falls back when none is declared, and
 * every declaration that breaks a rule is refused naming the provider
 */
class ProviderPresentationsTest extends TestCase
{
    use AssertsRefusal;

    public function testThePresentationIsReadAsDeclared(): void
    {
        $presentation = $this->presentations([
            'description' => 'Writes texts.',
            'icon' => 'auto_awesome',
            'key_hint' => 'sk-...',
            'console_hint' => 'Create a key in the provider console.',
            'sort_order' => '20',
        ])->of('acme');

        self::assertSame('Writes texts.', $presentation->getDescription());
        self::assertSame('auto_awesome', $presentation->getIcon());
        self::assertSame('sk-...', $presentation->getKeyHint());
        self::assertSame('Create a key in the provider console.', $presentation->getConsoleHint());
        self::assertSame(20, $presentation->getSortOrder());
    }

    public function testAnIntegerSortOrderIsKept(): void
    {
        self::assertSame(-5, $this->presentations(['sort_order' => -5])->of('acme')->getSortOrder());
    }

    public function testAProviderWithoutAPresentationAndAnUnknownCodeGetTheFallback(): void
    {
        $presentations = $this->presentations(null);

        foreach (['acme', 'plain', 'gone'] as $code) {
            $presentation = $presentations->of($code);
            self::assertSame('', $presentation->getDescription(), $code);
            self::assertSame(ProviderPresentationInterface::DEFAULT_ICON, $presentation->getIcon(), $code);
            self::assertSame('cloud', $presentation->getIcon(), $code);
            self::assertSame('', $presentation->getKeyHint(), $code);
            self::assertSame('', $presentation->getConsoleHint(), $code);
            self::assertSame(0, $presentation->getSortOrder(), $code);
        }
    }

    public function testAPartialPresentationKeepsTheOtherDefaults(): void
    {
        $presentation = $this->presentations(['description' => 'Writes texts.'])->of('acme');

        self::assertSame('cloud', $presentation->getIcon());
        self::assertSame(0, $presentation->getSortOrder());
    }

    /**
     * @param string $reason
     * @param mixed $presentation
     */
    #[DataProvider('invalidPresentations')]
    public function testABrokenPresentationIsRefusedNamingTheProvider(string $reason, mixed $presentation): void
    {
        $exception = self::assertDeclarationRefused($reason, fn () => $this->presentations($presentation));

        self::assertStringContainsString('"acme"', $exception->getMessage());
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function invalidPresentations(): array
    {
        $definition = InvalidDeclarationException::REASON_DEFINITION;

        return [
            'an icon with capitals' => [InvalidDeclarationException::REASON_ICON, ['icon' => 'Cloud']],
            'an icon with markup' => [InvalidDeclarationException::REASON_ICON, ['icon' => '<svg>']],
            'an empty icon' => [InvalidDeclarationException::REASON_ICON, ['icon' => '']],
            'an icon too long' => [InvalidDeclarationException::REASON_ICON, ['icon' => str_repeat('a', 41)]],
            'a key hint too long' => [
                InvalidDeclarationException::REASON_KEY_HINT,
                ['key_hint' => 'sk-' . str_repeat('x', 22)],
            ],
            'a key hint with a line break' => [InvalidDeclarationException::REASON_KEY_HINT, ['key_hint' => "sk-\n"]],
            'not an array' => [$definition, 'Writes texts.'],
            'an unknown key' => [$definition, ['label' => 'Acme']],
            'a description that is not a string' => [$definition, ['description' => ['Writes texts.']]],
            'a sort order that is not a number' => [$definition, ['sort_order' => 'first']],
            'a sort order as a float' => [$definition, ['sort_order' => 1.5]],
        ];
    }

    /**
     * The presentations over one provider `acme` declaring the given presentation, and one declaring none
     *
     * @param mixed $presentation
     * @return ProviderPresentations
     */
    private function presentations(mixed $presentation): ProviderPresentations
    {
        $acme = self::provider('Acme');
        if ($presentation !== null) {
            $acme['presentation'] = $presentation;
        }
        $registry = new ProviderRegistry(new ProviderFactory(), [
            'acme' => $acme,
            'plain' => self::provider('Plain'),
        ]);

        return new ProviderPresentations($registry, new PresentationDeclaration(new ProviderPresentationFactory()));
    }

    /**
     * A provider declaration without a presentation
     *
     * @param string $label
     * @return array<string, mixed>
     */
    private static function provider(string $label): array
    {
        return [
            'label' => $label,
            'protocol' => 'acme',
            'abilities' => ['writing'],
            'default_endpoint' => 'https://api.example.com',
        ];
    }
}
