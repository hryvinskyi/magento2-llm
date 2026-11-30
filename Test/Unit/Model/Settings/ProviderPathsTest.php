<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Settings;

use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The published paths of a provider's settings, and the provider a path belongs to
 */
class ProviderPathsTest extends TestCase
{
    public function testEachSettingHasItsPublishedPath(): void
    {
        $paths = new ProviderPaths();

        self::assertSame(
            'hryvinskyi_llm/provider_test_provider/credential',
            $paths->path('test_provider', 'credential')
        );
        self::assertSame('hryvinskyi_llm/provider_test_provider/endpoint', $paths->path('test_provider', 'endpoint'));
        self::assertSame('hryvinskyi_llm/provider_test_provider/model', $paths->path('test_provider', 'model'));
        self::assertSame(
            'hryvinskyi_llm/provider_test_provider/credential_origin',
            $paths->path('test_provider', ProviderPaths::CREDENTIAL_ORIGIN)
        );
    }

    #[DataProvider('pathsAndCodes')]
    public function testThePathNamesTheProvider(string $path, ?string $code): void
    {
        self::assertSame($code, (new ProviderPaths())->providerCodeOf($path));
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function pathsAndCodes(): array
    {
        return [
            'a credential' => ['hryvinskyi_llm/provider_test_provider/credential', 'test_provider'],
            'an endpoint' => ['hryvinskyi_llm/provider_test2/endpoint', 'test2'],
            'another section' => ['other_section/provider_test_provider/credential', null],
            'a group that is not a provider' => ['hryvinskyi_llm/general/enabled', null],
            'a code outside the grammar' => ['hryvinskyi_llm/provider_Test/credential', null],
            'a deeper path' => ['hryvinskyi_llm/provider_test/credential/extra', null],
        ];
    }
}
