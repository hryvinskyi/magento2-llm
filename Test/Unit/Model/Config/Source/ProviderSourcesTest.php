<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Config\Source;

use Hryvinskyi\Llm\Model\Config\Source\DecisionProviders;
use Hryvinskyi\Llm\Model\Config\Source\WritingProviders;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;

/**
 * The providers each ability's default may be set to, as the settings form lists them
 */
class ProviderSourcesTest extends TestCase
{
    use DeclaresTestProviders;

    public function testDecisionsListDecidingProvidersThenEstimatingOnes(): void
    {
        $options = (new DecisionProviders(self::testProviders()))->toOptionArray();

        self::assertSame(
            [
                ['value' => '', 'label' => 'No provider'],
                ['value' => 'test_decider', 'label' => 'Test decider'],
                ['value' => 'test_both', 'label' => 'Test both'],
                ['value' => 'test_writer', 'label' => 'Test writer (estimates)'],
            ],
            $this->rendered($options)
        );
    }

    public function testWritingListsWritingProviders(): void
    {
        $options = (new WritingProviders(self::testProviders()))->toOptionArray();

        self::assertSame(
            [
                ['value' => '', 'label' => 'No provider'],
                ['value' => 'test_writer', 'label' => 'Test writer'],
                ['value' => 'test_both', 'label' => 'Test both'],
            ],
            $this->rendered($options)
        );
    }

    public function testAProviderLabelIsTranslatedAsAPhrase(): void
    {
        $options = (new WritingProviders(self::testProviders()))->toOptionArray();

        self::assertSame('Test writer', $options[1]['label']->getText());
    }

    /**
     * @param list<array{value: string, label: Phrase}> $options
     * @return list<array{value: string, label: string}>
     */
    private function rendered(array $options): array
    {
        return array_map(
            static fn (array $option): array => ['value' => $option['value'], 'label' => (string) $option['label']],
            $options
        );
    }
}
