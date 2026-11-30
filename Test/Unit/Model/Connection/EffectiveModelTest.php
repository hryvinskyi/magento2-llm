<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Model\Connection\EffectiveModel;
use Hryvinskyi\Llm\Test\Unit\DeclaresTestProviders;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderSettings;
use PHPUnit\Framework\TestCase;

/**
 * The model a call names: the model a feature asks for, else the provider's model setting, else the model its module
 * declares; a blank override counts as none
 */
class EffectiveModelTest extends TestCase
{
    use DeclaresTestProviders;

    public function testTheDeclaredModelWhenNothingElseNamesOne(): void
    {
        $writer = self::testProviders()->get('test_writer');

        self::assertSame('writer-model', (new EffectiveModel(new ProviderSettings()))->of($writer));
        self::assertSame('writer-model', (new EffectiveModel(new ProviderSettings()))->of($writer, '  '));
    }

    public function testTheSettingBeatsTheDeclarationAndTheOverrideBeatsBoth(): void
    {
        $writer = self::testProviders()->get('test_writer');
        $models = new EffectiveModel((new ProviderSettings())->set('test_writer', 'sk-test', '', 'set-model'));

        self::assertSame('set-model', $models->of($writer));
        self::assertSame('set-model', $models->of($writer, null));
        self::assertSame('asked-model', $models->of($writer, ' asked-model '));
    }
}
