<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\ModelInfoFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Reads the catalogue a provider's item declares: `models` (item name = the model id) and `prices_as_of`.
 *
 * A model item is an array with `description` (a string), `context_tokens` (an integer of 0 or more, or a string of
 * one as `di.xml` numbers arrive), `price_in` and `price_out` (both or neither, each a decimal string PriceDecimal
 * reads: US dollars per million tokens), `recommended` (a boolean) and `aliases` (an array of model names), each
 * optional. Refused, each naming the provider:
 * - a model id that is not a model name (`model`);
 * - a price that is not such a decimal string, a float included, or one price without the other (`price`);
 * - more than one recommended model (`recommended`);
 * - an alias that is not a model name, is a model's id, or belongs to two models (`alias`);
 * - `prices_as_of` that is not a real `YYYY-MM-DD` date, or missing while a model has a price (`date`);
 * - anything else that cannot be read: not an array, a key it does not know, a value of the wrong type
 *   (`definition`).
 */
class CatalogueDeclaration
{
    private const MODEL_KEYS = ['description', 'context_tokens', 'price_in', 'price_out', 'recommended', 'aliases'];

    /**
     * Grammar of a count as a string
     */
    private const COUNT_PATTERN = '/^(0|[1-9][0-9]{0,9})$/D';

    /**
     * Grammar of a date: `YYYY-MM-DD`
     */
    private const DATE_PATTERN = '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D';

    /**
     * @param ModelInfoFactoryInterface $infoFactory
     * @param ModelPriceFactoryInterface $priceFactory
     * @param PriceDecimal $priceDecimal
     */
    public function __construct(
        private readonly ModelInfoFactoryInterface $infoFactory,
        private readonly ModelPriceFactoryInterface $priceFactory,
        private readonly PriceDecimal $priceDecimal
    ) {
    }

    /**
     * The models a provider declares, by id, in declaration order; none when it declares none
     *
     * @param string $providerCode
     * @param mixed $declared what the provider declares under `models`
     * @return array<string, ModelInfoInterface>
     * @throws InvalidDeclarationException
     */
    public function models(string $providerCode, mixed $declared): array
    {
        if ($declared === null) {
            return [];
        }
        if (!is_array($declared)) {
            $this->refuse($providerCode, 'declares "models" as something other than an array of models');
        }
        $models = [];
        foreach ($declared as $id => $model) {
            $id = (string) $id;
            $models[$id] = $this->model($providerCode, $id, $model);
        }
        $this->checkRecommended($providerCode, $models);
        $this->checkAliases($providerCode, $models);

        return $models;
    }

    /**
     * The date a provider's prices were read; empty when it declares none
     *
     * @param string $providerCode
     * @param mixed $declared what the provider declares under `prices_as_of`
     * @param array<string,ModelInfoInterface> $models the provider's models
     * @return string
     * @throws InvalidDeclarationException
     */
    public function pricesAsOf(string $providerCode, mixed $declared, array $models): string
    {
        $priced = array_filter($models, static fn (ModelInfoInterface $model): bool => $model->getPrice() !== null);
        if ($declared === null && $priced === []) {
            return '';
        }
        if (!is_string($declared) || !$this->isDate($declared)) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_DATE,
                sprintf(
                    'Provider "%s" needs "prices_as_of" as a real date written YYYY-MM-DD when a model has a price.',
                    $providerCode
                )
            );
        }

        return $declared;
    }

    /**
     * One model
     *
     * @param string $providerCode
     * @param string $id
     * @param mixed $declared
     * @return ModelInfoInterface
     * @throws InvalidDeclarationException
     */
    private function model(string $providerCode, string $id, mixed $declared): ModelInfoInterface
    {
        if (preg_match(ProviderInterface::MODEL_PATTERN, $id) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_MODEL,
                sprintf(
                    'Provider "%s" declares a model "%s" whose id does not match %s.',
                    $providerCode,
                    $id,
                    ProviderInterface::MODEL_PATTERN
                )
            );
        }
        if (!is_array($declared)) {
            $this->refuse($providerCode, sprintf('declares model "%s" as something other than an array', $id));
        }
        $unknown = array_diff(array_map('strval', array_keys($declared)), self::MODEL_KEYS);
        if ($unknown !== []) {
            $this->refuse(
                $providerCode,
                sprintf('declares unknown settings for model "%s": %s', $id, implode(', ', $unknown))
            );
        }
        $description = $declared['description'] ?? '';
        $recommended = $declared['recommended'] ?? false;
        $aliases = $declared['aliases'] ?? [];
        if (!is_string($description) || !is_bool($recommended) || !is_array($aliases)) {
            $this->refuse(
                $providerCode,
                sprintf('needs a string description, a boolean "recommended" and an array of aliases for "%s"', $id)
            );
        }
        $contextTokens = $this->count($providerCode, $id, $declared['context_tokens'] ?? 0);
        $price = $this->price($providerCode, $id, $declared['price_in'] ?? null, $declared['price_out'] ?? null);
        try {
            return $this->infoFactory->create(
                $id,
                $this->aliases($providerCode, $id, $aliases),
                $description,
                $contextTokens,
                $recommended,
                $price
            );
        } catch (InvalidDeclarationException $exception) {
            throw new InvalidDeclarationException(
                $exception->getReason(),
                sprintf(
                    'Provider "%s" declares a model that breaks a rule. %s',
                    $providerCode,
                    $exception->getMessage()
                ),
                $exception
            );
        }
    }

    /**
     * A model's price: both amounts or neither
     *
     * @param string $providerCode
     * @param string $id
     * @param mixed $in
     * @param mixed $out
     * @return ModelPriceInterface|null
     * @throws InvalidDeclarationException
     */
    private function price(string $providerCode, string $id, mixed $in, mixed $out): ?ModelPriceInterface
    {
        if ($in === null && $out === null) {
            return null;
        }
        $input = is_string($in) ? $this->priceDecimal->nanoPerToken($in) : null;
        $output = is_string($out) ? $this->priceDecimal->nanoPerToken($out) : null;
        if ($input === null || $output === null) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_PRICE,
                sprintf(
                    'Provider "%s" needs both "price_in" and "price_out" of model "%s" as US dollars per million '
                    . 'tokens written as a decimal string matching %s.',
                    $providerCode,
                    $id,
                    PriceDecimal::PATTERN
                )
            );
        }

        return $this->priceFactory->create($input, $output);
    }

    /**
     * A model's aliases, each a string, whatever their item names
     *
     * @param string $providerCode
     * @param string $id
     * @param array<mixed> $aliases
     * @return list<string>
     * @throws InvalidDeclarationException
     */
    private function aliases(string $providerCode, string $id, array $aliases): array
    {
        $strings = [];
        foreach ($aliases as $alias) {
            if (!is_string($alias)) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ALIAS,
                    sprintf('Provider "%s" needs every alias of model "%s" as a model name.', $providerCode, $id)
                );
            }
            $strings[] = $alias;
        }

        return $strings;
    }

    /**
     * A count: an integer of 0 or more, or a string of one
     *
     * @param string $providerCode
     * @param string $id
     * @param mixed $value
     * @return int
     * @throws InvalidDeclarationException
     */
    private function count(string $providerCode, string $id, mixed $value): int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (!is_string($value) || preg_match(self::COUNT_PATTERN, $value) !== 1) {
            $this->refuse(
                $providerCode,
                sprintf('needs "context_tokens" of model "%s" as an integer of 0 or more', $id)
            );
        }

        return (int) $value;
    }

    /**
     * At most one recommended model
     *
     * @param string $providerCode
     * @param array<string,ModelInfoInterface> $models
     * @return void
     * @throws InvalidDeclarationException
     */
    private function checkRecommended(string $providerCode, array $models): void
    {
        $recommended = array_filter($models, static fn (ModelInfoInterface $model): bool => $model->isRecommended());
        if (count($recommended) > 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_RECOMMENDED,
                sprintf(
                    'Provider "%s" recommends more than one model: %s.',
                    $providerCode,
                    implode(', ', array_keys($recommended))
                )
            );
        }
    }

    /**
     * Every alias belongs to one model and is no model's id
     *
     * @param string $providerCode
     * @param array<string,ModelInfoInterface> $models
     * @return void
     * @throws InvalidDeclarationException
     */
    private function checkAliases(string $providerCode, array $models): void
    {
        $owners = [];
        foreach ($models as $id => $model) {
            foreach ($model->getAliases() as $alias) {
                if (isset($models[$alias]) || isset($owners[$alias])) {
                    throw new InvalidDeclarationException(
                        InvalidDeclarationException::REASON_ALIAS,
                        sprintf(
                            'Provider "%s" declares the alias "%s" of model "%s" for another model as well.',
                            $providerCode,
                            $alias,
                            $id
                        )
                    );
                }
                $owners[$alias] = $id;
            }
        }
    }

    /**
     * Whether a text is a real date written `YYYY-MM-DD`
     *
     * @param string $value
     * @return bool
     */
    private function isDate(string $value): bool
    {
        return preg_match(self::DATE_PATTERN, $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    /**
     * Refuse a catalogue that cannot be read
     *
     * @param string $providerCode
     * @param string $problem
     * @return never
     * @throws InvalidDeclarationException
     */
    private function refuse(string $providerCode, string $problem): never
    {
        throw new InvalidDeclarationException(
            InvalidDeclarationException::REASON_DEFINITION,
            sprintf('Provider "%s" %s.', $providerCode, $problem)
        );
    }
}
