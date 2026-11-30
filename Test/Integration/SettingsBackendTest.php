<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Model\Config\Backend\Endpoint;
use Hryvinskyi\Llm\Model\Config\Backend\Thresholds;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The endpoint's and the thresholds' backend models, saved the way the platform saves a configuration value
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class SettingsBackendTest extends TestCase
{
    use DeclaresTestProviders;

    private const ENDPOINT = 'hryvinskyi_llm/provider_test_provider/endpoint';
    private const YES_AT = 'hryvinskyi_llm/decision/yes_at';
    private const NO_AT = 'hryvinskyi_llm/decision/no_at';

    /**
     * @var list<string>
     */
    private array $invalidatedBefore = [];

    protected function setUp(): void
    {
        $this->invalidatedBefore = array_keys($this->service(TypeListInterface::class)->getInvalidated());
    }

    protected function tearDown(): void
    {
        $cacheTypes = $this->service(TypeListInterface::class);
        foreach (array_keys($cacheTypes->getInvalidated()) as $type) {
            if (!in_array($type, $this->invalidatedBefore, true)) {
                $cacheTypes->cleanType($type);
            }
        }
    }

    public function testAnEndpointIsStoredWithoutItsTrailingSlash(): void
    {
        $this->save(Endpoint::class, self::ENDPOINT, 'https://other.test.example/v1/', null);

        self::assertSame('https://other.test.example/v1', $this->stored(self::ENDPOINT));
    }

    public function testAnEmptyEndpointIsStoredAsTheDefault(): void
    {
        $this->save(Endpoint::class, self::ENDPOINT, '  ', null);

        self::assertSame('', $this->stored(self::ENDPOINT));
    }

    public function testAValueThatIsNotAnEndpointIsRefused(): void
    {
        try {
            $this->save(Endpoint::class, self::ENDPOINT, 'https://user:hunter2@other.test.example', null);
            self::fail('A value that is not an endpoint was saved.');
        } catch (LocalizedException $exception) {
            self::assertStringNotContainsString('hunter2', $exception->getMessage());
        }

        self::assertNull($this->stored(self::ENDPOINT));
    }

    /**
     * @param array<string, string|null>|null $submitted
     */
    #[DataProvider('usablePairs')]
    public function testAUsablePairIsSaved(string $path, string $value, ?array $submitted): void
    {
        $this->save(Thresholds::class, $path, $value, $submitted);

        self::assertSame($value, $this->stored($path));
    }

    /**
     * @param array<string, string|null>|null $submitted
     */
    #[DataProvider('unusablePairs')]
    public function testAPairThatIsNotUsableIsRefused(string $path, string $value, ?array $submitted): void
    {
        $this->expectException(LocalizedException::class);

        $this->save(Thresholds::class, $path, $value, $submitted);
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, string|null>|null}>
     */
    public static function usablePairs(): array
    {
        return [
            'yes with its sibling submitted' => [self::YES_AT, '0.7', ['yes_at' => '0.7', 'no_at' => '0.3']],
            'no with its sibling submitted' => [self::NO_AT, '0.3', ['yes_at' => '0.7', 'no_at' => '0.3']],
            'yes alone, against the stored no' => [self::YES_AT, '0.5', null],
            'yes with no set to its default' => [self::YES_AT, '0.5', ['yes_at' => '0.5', 'no_at' => null]],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: array<string, string|null>|null}>
     */
    public static function unusablePairs(): array
    {
        return [
            'swapped' => [self::YES_AT, '0.2', ['yes_at' => '0.2', 'no_at' => '0.8']],
            'equal' => [self::NO_AT, '0.5', ['yes_at' => '0.5', 'no_at' => '0.5']],
            'not a number' => [self::YES_AT, 'high', ['yes_at' => 'high', 'no_at' => '0.1']],
            'above 1' => [self::YES_AT, '1.5', ['yes_at' => '1.5', 'no_at' => '0.1']],
            'yes alone, below the stored no' => [self::YES_AT, '0.1', null],
            'no with yes set to its default, above it' => [self::NO_AT, '0.9', ['yes_at' => null, 'no_at' => '0.9']],
        ];
    }

    /**
     * Save a value as the platform does, with its group's submitted values when it comes from the form
     *
     * @param class-string<Value> $backendModel
     * @param string $path
     * @param string $value
     * @param array<string, string|null>|null $groupValues
     * @return void
     */
    private function save(string $backendModel, string $path, string $value, ?array $groupValues): void
    {
        $model = $this->newInstance($backendModel);
        $model->addData(['path' => $path, 'value' => $value, 'scope' => 'default', 'scope_id' => 0]);
        if ($groupValues !== null) {
            $model->setData('fieldset_data', $groupValues);
        }
        $model->save();
    }

    /**
     * The value stored at a default-scope path; null when there is no row
     *
     * @param string $path
     * @return string|null
     */
    private function stored(string $path): ?string
    {
        $resource = $this->service(ResourceConnection::class);
        $connection = $resource->getConnection();
        $values = $connection->fetchCol(
            $connection->select()
                ->from($resource->getTableName('core_config_data'), ['value'])
                ->where('path = ?', $path)
                ->where('scope = ?', 'default')
                ->where('scope_id = ?', 0)
        );
        if ($values === []) {
            return null;
        }
        $value = reset($values);

        return is_scalar($value) ? (string) $value : '';
    }
}
