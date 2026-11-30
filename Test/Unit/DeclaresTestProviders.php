<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit;

use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Provider\ProviderRegistry;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;

/**
 * Registries of test providers and features, declared the way other modules declare them
 *
 * Providers: `test_decider` (decision), `test_writer` (writing) and `test_both`, each with a default endpoint and
 * model. Features: `test_decide` (decision, the default limit of 200), `test_write` (writing, 50 a day) and
 * `test_unlimited` (writing, declared without a limit).
 */
trait DeclaresTestProviders
{
    private static function testProviders(): ProviderRegistry
    {
        $provider = static fn (array $abilities, string $host): array => [
            'label' => 'Test ' . $host,
            'protocol' => 'test_protocol',
            'abilities' => $abilities,
            'default_endpoint' => 'https://' . $host . '.test.example',
            'default_model' => $host . '-model',
        ];

        return new ProviderRegistry(new ProviderFactory(), [
            'test_decider' => $provider(['decision'], 'decider'),
            'test_writer' => $provider(['writing'], 'writer'),
            'test_both' => $provider(['decision', 'writing'], 'both'),
        ]);
    }

    private static function testFeatures(): FeatureRegistry
    {
        return new FeatureRegistry([
            'test_decide' => new Feature('test_decide', 'Test decide', 'decision', 'Test_Module', 'A test text.'),
            'test_write' => new Feature('test_write', 'Test write', 'writing', 'Test_Module', 'A test text.', 50),
            'test_unlimited' => new Feature(
                'test_unlimited',
                'Test unlimited',
                'writing',
                'Test_Module',
                'A test text.',
                0
            ),
        ]);
    }
}
