<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\ModelTier;
use Hryvinskyi\Llm\Model\Wizard\FeaturesRequestReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The features endpoint reads a list of features, each with its key, switch, tier and an optional daily limit; any
 * other shape is refused as `features`
 */
class FeaturesRequestReaderTest extends TestCase
{
    use AssertsWizardRefusal;

    public function testEachFeatureIsReadInOrderAndALimitLeftOutReadsAsNone(): void
    {
        self::assertSame(
            [
                ['key' => 'a', 'enabled' => true, 'tier' => ModelTier::Stronger, 'dailyLimit' => 5],
                ['key' => 'b', 'enabled' => false, 'tier' => ModelTier::Default, 'dailyLimit' => null],
            ],
            (new FeaturesRequestReader())->read(['features' => [
                ['key' => 'a', 'enabled' => true, 'tier' => 'stronger', 'dailyLimit' => 5],
                ['key' => 'b', 'enabled' => false, 'tier' => 'default'],
            ]])
        );
    }

    /**
     * @param array<mixed> $body
     */
    #[DataProvider('refusedBodies')]
    public function testABodyOfTheWrongShapeIsRefused(array $body): void
    {
        self::assertWizardRefused('features', static fn () => (new FeaturesRequestReader())->read($body));
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function refusedBodies(): array
    {
        $feature = ['key' => 'a', 'enabled' => true, 'tier' => 'default'];

        return [
            'no features' => [[]],
            'features as an object' => [['features' => ['a' => $feature]]],
            'a feature that is no object' => [['features' => ['a']]],
            'no key' => [['features' => [['enabled' => true, 'tier' => 'default']]]],
            'a switch that is text' => [['features' => [['enabled' => '1'] + $feature]]],
            'an unknown tier' => [['features' => [['tier' => 'strongest'] + $feature]]],
            'a limit with decimals' => [['features' => [['dailyLimit' => 1.5] + $feature]]],
            'a limit as text' => [['features' => [['dailyLimit' => '5'] + $feature]]],
        ];
    }
}
