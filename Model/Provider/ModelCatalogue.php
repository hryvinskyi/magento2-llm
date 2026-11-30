<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ModelCatalogueInterface;

/**
 * The catalogue of every declared provider, read from the provider registry when this reader is built: a
 * catalogue declared wrong fails here, naming its provider.
 *
 * A model is found by its exact id or by an alias its entry declares, and by nothing else.
 */
class ModelCatalogue implements ModelCatalogueInterface
{
    /**
     * @var array<string, array<string, ModelInfoInterface>>
     */
    private readonly array $models;

    /**
     * @var array<string, array<string, ModelInfoInterface>>
     */
    private readonly array $byAlias;

    /**
     * @var array<string, string>
     */
    private readonly array $pricesAsOf;

    /**
     * @param DeclaredProviderDataInterface $declarations
     * @param CatalogueDeclaration $catalogueDeclaration
     * @throws InvalidDeclarationException
     */
    public function __construct(
        DeclaredProviderDataInterface $declarations,
        CatalogueDeclaration $catalogueDeclaration
    ) {
        $models = [];
        $byAlias = [];
        $pricesAsOf = [];
        foreach ($declarations->providerCodes() as $code) {
            $declared = $catalogueDeclaration->models($code, $declarations->declaredValue($code, 'models'));
            $models[$code] = $declared;
            $byAlias[$code] = $this->byAlias($declared);
            $pricesAsOf[$code] = $catalogueDeclaration->pricesAsOf(
                $code,
                $declarations->declaredValue($code, 'prices_as_of'),
                $declared
            );
        }
        $this->models = $models;
        $this->byAlias = $byAlias;
        $this->pricesAsOf = $pricesAsOf;
    }

    /**
     * @inheritDoc
     */
    public function forProvider(string $providerCode): array
    {
        return $this->models[$providerCode] ?? [];
    }

    /**
     * @inheritDoc
     */
    public function find(string $providerCode, string $model): ?ModelInfoInterface
    {
        return $this->models[$providerCode][$model] ?? $this->byAlias[$providerCode][$model] ?? null;
    }

    /**
     * @inheritDoc
     */
    public function pricesAsOf(string $providerCode): string
    {
        return $this->pricesAsOf[$providerCode] ?? '';
    }

    /**
     * A provider's models by each of their aliases
     *
     * @param array<string,ModelInfoInterface> $models
     * @return array<string, ModelInfoInterface>
     */
    private function byAlias(array $models): array
    {
        $byAlias = [];
        foreach ($models as $model) {
            foreach ($model->getAliases() as $alias) {
                $byAlias[$alias] = $model;
            }
        }

        return $byAlias;
    }
}
