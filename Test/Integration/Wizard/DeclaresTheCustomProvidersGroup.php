<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration\Wizard;

use Hryvinskyi\Llm\Model\Config\Backend\Credential;
use Hryvinskyi\Llm\Model\Config\Backend\Endpoint;
use Hryvinskyi\Llm\Model\Config\Backend\ManualPrices;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Data as StructureData;
use Magento\Framework\App\ResourceConnection;

/**
 * The settings group of the custom test provider on the configuration page, added the way a provider module's own
 * page declaration adds it: the endpoint, both models, the key and the manual prices, with the module's save rules
 * for the endpoint, the key and the prices; and the module's stored rows, read straight from the database
 *
 * For a class that also uses the trait declaring the test providers.
 */
trait DeclaresTheCustomProvidersGroup
{
    /**
     * Add the custom test provider's settings group to the configuration page's structure
     *
     * @return void
     */
    private function declareTheCustomProvidersGroup(): void
    {
        $field = static fn (string $id, string $type, ?string $backend): array => array_filter([
            'id' => $id,
            'type' => $type,
            'showInDefault' => '1',
            'path' => 'hryvinskyi_llm/provider_test_custom',
            '_elementType' => 'field',
            'backend_model' => $backend,
        ], static fn (?string $value): bool => $value !== null);
        $this->service(StructureData::class)->merge(['sections' => ['hryvinskyi_llm' => ['children' => [
            'provider_test_custom' => [
                'id' => 'provider_test_custom',
                'showInDefault' => '1',
                'path' => 'hryvinskyi_llm',
                '_elementType' => 'group',
                'children' => [
                    'endpoint' => $field('endpoint', 'text', Endpoint::class),
                    'model' => $field('model', 'text', null),
                    'strong_model' => $field('strong_model', 'text', null),
                    'credential' => $field('credential', 'obscure', Credential::class),
                    'manual_prices' => $field('manual_prices', 'text', ManualPrices::class),
                ],
            ],
        ]]]]);
        $this->testObjectManager()->removeSharedInstance(Structure::class);
    }

    /**
     * The AI module's rows at the default scope, by path
     *
     * @return array<string, string|null>
     */
    private function rows(): array
    {
        $resource = $this->service(ResourceConnection::class);
        $connection = $resource->getConnection();
        $rows = [];
        foreach ($connection->fetchPairs(
            $connection->select()
                ->from($resource->getTableName('core_config_data'), ['path', 'value'])
                ->where('path LIKE ?', 'hryvinskyi_llm/%')
                ->where('scope = ?', 'default')
                ->where('scope_id = ?', 0)
                ->order('path')
        ) as $path => $value) {
            $rows[(string) $path] = is_scalar($value) ? (string) $value : null;
        }

        return $rows;
    }
}
