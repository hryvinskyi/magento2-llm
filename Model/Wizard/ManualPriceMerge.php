<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Model\Price\ManualPriceRules;

/**
 * Merges the prices the setup wizard sends for some models into a provider's stored manual price rows, as the
 * configuration page's price field keeps them.
 *
 * A model the wizard sends a price for gets exactly one row: its stored row is replaced where it stands, or a row is
 * added at the end. A model sent with both prices empty loses its row. Every other stored row is kept as stored —
 * its key, its cells, its place — and checking the result is left to the rules every save of the field applies. The
 * platform's empty template row is left out.
 *
 * The key of an added row is derived from the model id, so the same prices sent twice leave the same rows.
 *
 * @phpstan-type PriceText array{in: string, out: string}
 */
class ManualPriceMerge
{
    /**
     * The key the platform's array field adds for its empty template row
     */
    private const EMPTY_TEMPLATE_KEY = '__empty';

    /**
     * The rows once the prices sent are merged in
     *
     * @param array<mixed> $stored the stored rows, by row key; anything that is not a row is kept as it is
     * @param array<string,PriceText> $prices by model id
     * @return array<string, mixed> by row key
     */
    public function merged(array $stored, array $prices): array
    {
        $rows = [];
        $placed = [];
        foreach ($stored as $key => $row) {
            $key = (string) $key;
            if ($key === self::EMPTY_TEMPLATE_KEY) {
                continue;
            }
            $model = $this->modelOf($row);
            if ($model === null || !isset($prices[$model])) {
                $rows[$key] = $row;
                continue;
            }
            if (!isset($placed[$model]) && !$this->removes($prices[$model])) {
                $rows[$key] = $this->row($model, $prices[$model]);
            }
            $placed[$model] = true;
        }
        foreach ($prices as $model => $price) {
            if (!isset($placed[$model]) && !$this->removes($price)) {
                $rows[$this->keyOf($model)] = $this->row($model, $price);
            }
        }

        return $rows;
    }

    /**
     * The model id a stored row names; null for anything that is not a row with a model id
     *
     * @param mixed $row
     * @return string|null
     */
    private function modelOf(mixed $row): ?string
    {
        $model = is_array($row) ? ($row[ManualPriceRules::COLUMN_MODEL] ?? null) : null;

        return is_scalar($model) ? trim((string) $model) : null;
    }

    /**
     * Whether a price sent takes the model's row away: both prices empty
     *
     * @param PriceText $price
     * @return bool
     */
    private function removes(array $price): bool
    {
        return trim($price['in']) === '' && trim($price['out']) === '';
    }

    /**
     * A row of the field
     *
     * @param string $model
     * @param PriceText $price
     * @return array{model: string, price_in: string, price_out: string}
     */
    private function row(string $model, array $price): array
    {
        return [
            ManualPriceRules::COLUMN_MODEL => $model,
            ManualPriceRules::COLUMN_PRICE_IN => trim($price['in']),
            ManualPriceRules::COLUMN_PRICE_OUT => trim($price['out']),
        ];
    }

    /**
     * The key of a row added for a model: the same for the same model id
     *
     * @param string $model
     * @return string
     */
    private function keyOf(string $model): string
    {
        return '_' . substr(hash('sha256', $model), 0, 20);
    }
}
