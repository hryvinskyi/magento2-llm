<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\FeatureSettingRefusal;
use Hryvinskyi\Llm\Api\Exception\InvalidFeatureSettingException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureSettingFactoryInterface;
use Hryvinskyi\Llm\Api\FeatureSettingRepositoryInterface;
use Hryvinskyi\Llm\Model\ResourceModel\FeatureSetting as FeatureSettingResource;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Feature settings stored in their own table, keyed by the feature key: the default without a row, a round trip,
 * a row nobody registers any more, and every refusal
 */
#[
    AppArea('adminhtml'),
    DbIsolation(true),
]
class FeatureSettingRepositoryTest extends TestCase
{
    use DeclaresTestProviders;

    protected function setUp(): void
    {
        $this->declareTestProviders();
    }

    protected function tearDown(): void
    {
        $this->forgetTestProviders();
    }

    public function testARegisteredFeatureWithoutARowIsOffAndOverridesNothing(): void
    {
        $setting = $this->repository()->get('test_write');

        self::assertSame('test_write', $setting->getFeatureKey());
        self::assertFalse($setting->isEnabled());
        self::assertNull($setting->getProviderCode());
        self::assertNull($setting->getModel());
        self::assertNull($setting->getDailyLimit());
    }

    public function testASavedSettingIsReadBack(): void
    {
        $repository = $this->repository();
        $repository->save($this->factory()->create('test_write', true, 'test_provider', 'chosen-model', 0));
        $repository->save($this->factory()->create('test_decide', true, null, null, 25));

        $write = $this->repository()->get('test_write');
        $decide = $this->repository()->all()['test_decide'];

        self::assertTrue($write->isEnabled());
        self::assertSame('test_provider', $write->getProviderCode());
        self::assertSame('chosen-model', $write->getModel());
        self::assertSame(0, $write->getDailyLimit());
        self::assertTrue($decide->isEnabled());
        self::assertNull($decide->getProviderCode());
        self::assertSame(25, $decide->getDailyLimit());
    }

    public function testSavingAgainReplacesTheRow(): void
    {
        $repository = $this->repository();
        $repository->save($this->factory()->create('test_write', true, 'test_provider', 'chosen-model', 10));
        $repository->save($this->factory()->create('test_write', false));

        $setting = $repository->get('test_write');

        self::assertFalse($setting->isEnabled());
        self::assertNull($setting->getProviderCode());
        self::assertNull($setting->getModel());
        self::assertNull($setting->getDailyLimit());
    }

    public function testARowOfAFeatureNobodyRegistersIsIgnoredAndKept(): void
    {
        $resource = $this->service(FeatureSettingResource::class);
        $resource->write('removed_feature', true, 'test_provider', null, 5, 'default');

        $all = $this->repository()->all();

        self::assertSame(['test_write', 'test_decide'], array_keys($all));
        self::assertNotNull($resource->readOne('removed_feature'), 'The row was deleted.');
        $this->expectException(UnknownFeatureException::class);
        $this->repository()->get('removed_feature');
    }

    #[DataProvider('refusals')]
    public function testASettingOutsideTheRulesIsRefusedAndNothingIsStored(
        FeatureSettingRefusal $reason,
        string $featureKey,
        ?string $providerCode,
        ?string $model,
        ?int $dailyLimit
    ): void {
        try {
            $this->repository()->save(
                $this->factory()->create($featureKey, true, $providerCode, $model, $dailyLimit)
            );
            self::fail(sprintf('Expected the refusal "%s".', $reason->value));
        } catch (InvalidFeatureSettingException $exception) {
            self::assertSame($reason, $exception->getReason());
        }

        self::assertNull($this->service(FeatureSettingResource::class)->readOne($featureKey));
    }

    /**
     * @return array<string, array{0: FeatureSettingRefusal, 1: string, 2: string|null, 3: string|null, 4: int|null}>
     */
    public static function refusals(): array
    {
        return [
            'an unregistered feature' => [
                FeatureSettingRefusal::UnknownFeature, 'nobody_registers_this', null, null, null,
            ],
            'an undeclared provider' => [FeatureSettingRefusal::Provider, 'test_write', 'gone', null, null],
            'a provider without the ability' => [
                FeatureSettingRefusal::Provider, 'test_write', 'test_decider', null, null,
            ],
            'a model outside the grammar' => [FeatureSettingRefusal::Model, 'test_write', 'test_provider', 'a b', null],
            'a model without a provider' => [
                FeatureSettingRefusal::ModelWithoutProvider, 'test_write', null, 'm-1', null,
            ],
            'a limit over a million' => [FeatureSettingRefusal::DailyLimit, 'test_write', null, null, 1000001],
        ];
    }

    private function repository(): FeatureSettingRepositoryInterface
    {
        return $this->service(FeatureSettingRepositoryInterface::class);
    }

    private function factory(): FeatureSettingFactoryInterface
    {
        return $this->service(FeatureSettingFactoryInterface::class);
    }
}
