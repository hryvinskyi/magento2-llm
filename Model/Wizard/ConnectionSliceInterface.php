<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * The setup wizard's `connection` item as the page starts from it and as its save endpoint answers it
 *
 * Plain JSON data and nothing secret: the whole slice goes to the browser. Of a key it says only whether one is set.
 * The catalogues are listed in the order of the providers, one per provider offered.
 *
 * @phpstan-import-type Offer from ProviderOffers
 * @phpstan-import-type TryIt from ConnectionLinks
 * @phpstan-import-type Catalogue from CatalogueSlice
 * @phpstan-type Named array{code: string, label: string}
 * @phpstan-type Slice array{
 *     providers: list<Offer>,
 *     current: array{
 *         provider: Named|null,
 *         endpoint: string,
 *         model: string,
 *         strongModel: string,
 *         decisionProvider: Named|null,
 *         enabled: bool
 *     },
 *     catalogues: list<Catalogue>,
 *     links: array{usage: string, tryIt: TryIt|null}
 * }
 */
interface ConnectionSliceInterface
{
    /**
     * The slice as the store holds the connection now
     *
     * @return Slice
     * @throws InvalidDeclarationException When a provider's or a feature's presentation is declared wrong
     */
    public function build(): array;
}
