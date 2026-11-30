<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Price;

use Hryvinskyi\Llm\Api\Data\ModelPriceFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ModelCatalogueInterface;
use Hryvinskyi\Llm\Model\Provider\PriceDecimal;

/**
 * The rules of a provider's manual prices: rows of a model id, an input price and an output price, in US dollars
 * per million tokens.
 *
 * A row whose three cells are empty is left out. Every other row has a model name and both prices; a price is a
 * decimal of the catalogue's grammar (up to three decimals, read digit by digit and never through a float) of at
 * most MAX_DOLLARS_PER_MILLION; a model id is given once (aliases are not resolved here); there are at most MAX_ROWS
 * rows; and none names a model the provider's catalogue prices, under its id or an alias, because the catalogue
 * always wins.
 *
 * A save is checked whole and refused at the first rule a row breaks. Stored rows are read leniently: a row that
 * breaks a rule is left out and counted, and the others stand. The catalogue is not asked then: whoever reads a
 * price asks the catalogue first.
 */
class ManualPriceRules
{
    public const MAX_ROWS = 20;
    public const MAX_DOLLARS_PER_MILLION = 10000;
    public const COLUMN_MODEL = 'model';
    public const COLUMN_PRICE_IN = 'price_in';
    public const COLUMN_PRICE_OUT = 'price_out';

    /**
     * The highest price, in billionths of a US dollar per token
     */
    private const MAX_NANO_PER_TOKEN = self::MAX_DOLLARS_PER_MILLION * 1000;

    /**
     * The key the platform's array field adds for its empty template row
     */
    private const EMPTY_TEMPLATE_KEY = '__empty';

    /**
     * @param PriceDecimal $decimals
     * @param ModelCatalogueInterface $catalogue
     * @param ModelPriceFactoryInterface $prices
     */
    public function __construct(
        private readonly PriceDecimal $decimals,
        private readonly ModelCatalogueInterface $catalogue,
        private readonly ModelPriceFactoryInterface $prices
    ) {
    }

    /**
     * The rows a save keeps, by their own keys and in order, without the empty ones
     *
     * @param string $providerCode
     * @param array<mixed> $rows the field's rows, by row key
     * @return array<string, array{model: string, price_in: string, price_out: string}>
     * @throws ManualPriceRefusedException at the first rule a row breaks
     * @throws InvalidDeclarationException when the provider's catalogue is declared wrong
     */
    public function checked(string $providerCode, array $rows): array
    {
        $filled = $this->filled($rows)['rows'];
        if (count($filled) > self::MAX_ROWS) {
            throw new ManualPriceRefusedException(
                ManualPriceRefusal::TooManyRows,
                0,
                '',
                sprintf('At most %d manual prices are kept.', self::MAX_ROWS)
            );
        }
        $seen = [];
        $checked = [];
        foreach ($filled as $key => $row) {
            $this->priceOf($row, $seen);
            if ($this->catalogue->find($providerCode, $row['model'])?->getPrice() !== null) {
                throw new ManualPriceRefusedException(
                    ManualPriceRefusal::CataloguePriced,
                    $row['row'],
                    $row['model'],
                    sprintf('Row %d: the provider\'s price list already prices this model.', $row['row'])
                );
            }
            $seen[$row['model']] = true;
            $checked[$key] = [
                self::COLUMN_MODEL => $row['model'],
                self::COLUMN_PRICE_IN => $row['price_in'],
                self::COLUMN_PRICE_OUT => $row['price_out'],
            ];
        }

        return $checked;
    }

    /**
     * The prices of the stored rows that keep the rules, by model id, and how many rows were left out
     *
     * Of a model given twice the first row stands; rows after the first MAX_ROWS that are not empty are left out.
     *
     * @param array<mixed> $rows the stored rows
     * @return array{prices: array<string, ModelPriceInterface>, ignored: int}
     */
    public function prices(array $rows): array
    {
        $filled = $this->filled($rows);
        $ignored = $filled['malformed'];
        $prices = [];
        $position = 0;
        foreach ($filled['rows'] as $row) {
            $position++;
            if ($position > self::MAX_ROWS) {
                $ignored++;
                continue;
            }
            try {
                $prices[$row['model']] = $this->priceOf($row, $prices);
            } catch (ManualPriceRefusedException) {
                $ignored++;
            }
        }

        return ['prices' => $prices, 'ignored' => $ignored];
    }

    /**
     * The rows that are not empty, by their keys, with their position among all rows
     *
     * Also how many entries are not rows at all.
     *
     * @param array<mixed> $rows
     * @return array{
     *     rows: array<string, array{row: int, model: string, price_in: string, price_out: string}>,
     *     malformed: int
     * }
     */
    private function filled(array $rows): array
    {
        $filled = [];
        $malformed = 0;
        $position = 0;
        foreach ($rows as $key => $row) {
            if ((string) $key === self::EMPTY_TEMPLATE_KEY) {
                continue;
            }
            $position++;
            if (!is_array($row)) {
                $malformed++;
                continue;
            }
            $cells = [
                'row' => $position,
                'model' => $this->cell($row, self::COLUMN_MODEL),
                'price_in' => $this->cell($row, self::COLUMN_PRICE_IN),
                'price_out' => $this->cell($row, self::COLUMN_PRICE_OUT),
            ];
            if ($cells['model'] !== '' || $cells['price_in'] !== '' || $cells['price_out'] !== '') {
                $filled[(string) $key] = $cells;
            }
        }

        return ['rows' => $filled, 'malformed' => $malformed];
    }

    /**
     * One cell of a row as trimmed text; empty when it is missing or not a scalar
     *
     * @param array<mixed> $row
     * @param string $column
     * @return string
     */
    private function cell(array $row, string $column): string
    {
        $value = $row[$column] ?? '';

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /**
     * The price of one row that is not empty, checked against every rule but the catalogue's
     *
     * @param array{row:int,model:string,price_in:string,price_out:string} $row
     * @param array<string,mixed> $seen the model ids of the rows before it
     * @return ModelPriceInterface
     * @throws ManualPriceRefusedException
     */
    private function priceOf(array $row, array $seen): ModelPriceInterface
    {
        $number = $row['row'];
        $model = $row['model'];
        if (preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
            throw new ManualPriceRefusedException(
                ManualPriceRefusal::ModelId,
                $number,
                '',
                sprintf('Row %d: the model id is not a model name.', $number)
            );
        }
        if ($row['price_in'] === '' || $row['price_out'] === '') {
            throw new ManualPriceRefusedException(
                ManualPriceRefusal::BothPrices,
                $number,
                $model,
                sprintf('Row %d: a manual price needs both the input and the output price.', $number)
            );
        }
        $input = $this->amount($row['price_in'], $number, $model);
        $output = $this->amount($row['price_out'], $number, $model);
        if (isset($seen[$model])) {
            throw new ManualPriceRefusedException(
                ManualPriceRefusal::Duplicate,
                $number,
                $model,
                sprintf('Row %d: the model is given in an earlier row.', $number)
            );
        }

        return $this->prices->create($input, $output);
    }

    /**
     * A price in billionths of a US dollar per token
     *
     * @param string $dollarsPerMillion
     * @param int $number
     * @param string $model
     * @return int
     * @throws ManualPriceRefusedException
     */
    private function amount(string $dollarsPerMillion, int $number, string $model): int
    {
        $nano = $this->decimals->nanoPerToken($dollarsPerMillion);
        if ($nano === null) {
            throw new ManualPriceRefusedException(
                ManualPriceRefusal::Price,
                $number,
                $model,
                sprintf('Row %d: a price is a number of dollars with up to three decimals, 0 or more.', $number)
            );
        }
        if ($nano > self::MAX_NANO_PER_TOKEN) {
            throw new ManualPriceRefusedException(
                ManualPriceRefusal::PriceTooHigh,
                $number,
                $model,
                sprintf('Row %d: a price is at most %d dollars.', $number, self::MAX_DOLLARS_PER_MILLION)
            );
        }

        return $nano;
    }
}
