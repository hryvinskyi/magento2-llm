<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Feature;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use PHPUnit\Framework\TestCase;

class FeatureRegistryTest extends TestCase
{
    use AssertsRefusal;

    public function testItFindsEveryRegisteredFeatureByKey(): void
    {
        $first = $this->feature('sample_feature');
        $second = $this->feature('other_feature');

        $registry = new FeatureRegistry(['sample_feature' => $first, 'other_feature' => $second]);

        self::assertSame($first, $registry->get('sample_feature'));
        self::assertTrue($registry->has('other_feature'));
        self::assertFalse($registry->has('missing'));
        self::assertSame(['sample_feature' => $first, 'other_feature' => $second], $registry->all());
    }

    public function testAnEmptyRegistryHoldsNothing(): void
    {
        self::assertSame([], (new FeatureRegistry())->all());
    }

    public function testAnUnknownKeyThrows(): void
    {
        $registry = new FeatureRegistry(['sample_feature' => $this->feature('sample_feature')]);

        try {
            $registry->get('missing');
            self::fail('An unknown key was answered.');
        } catch (UnknownFeatureException $exception) {
            self::assertSame('missing', $exception->getFeatureKey());
            self::assertSame(UnknownFeatureException::REASON, $exception->getReason());
        }
    }

    public function testAnItemNamedAfterAnotherKeyIsRefused(): void
    {
        $feature = $this->feature('sample_feature');

        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_MISMATCH,
            static fn () => new FeatureRegistry(['other_name' => $feature])
        );
    }

    public function testTwoItemsWithTheSameKeyAreRefused(): void
    {
        $first = $this->feature('sample_feature');
        $second = $this->feature('sample_feature');

        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_DUPLICATE,
            static fn () => new FeatureRegistry(['sample_feature' => $first, 'copy' => $second])
        );
    }

    public function testAnItemThatIsNotAFeatureIsRefused(): void
    {
        self::assertDeclarationRefused(
            InvalidDeclarationException::REASON_DEFINITION,
            static fn () => new FeatureRegistry(['sample_feature' => ['key' => 'sample_feature']])
        );
    }

    private function feature(string $key): Feature
    {
        return new Feature($key, 'Sample', 'writing', 'Acme_Sample', 'What leaves the store.');
    }
}
