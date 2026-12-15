<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\PriceQuoteInterface;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ModelPricesInterface;
use Hryvinskyi\Llm\Model\Money\BudgetSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\ModuleSettingsInterface;
use Hryvinskyi\Llm\Model\Usage\MonthFigures;

/**
 * The money budget as the Usage page's top card shows it for a month: what was spent against the budget, the policy,
 * the share used, when it starts again, where the month is heading at the pace so far, the calls that had no price,
 * and where the price of the selected provider's default model comes from
 *
 * The card uses the writing default when set and otherwise uses the conversation default. A call without a price
 * adds nothing to the spend, and the budget neither counts nor stops it. When the selected provider's default model
 * has no price, `priceSource` is `none` and `inactiveUnpriced` is true. When no model is selected, `priceSource` is
 * `none` and `inactiveUnpriced` is false.
 *
 * Amounts are billionths of a US dollar, as whole numbers; the reset moment is UTC.
 *
 * @phpstan-type Budget array{
 *     spentNano: int,
 *     budgetNano: int|null,
 *     policy: string,
 *     shareUsed: float|null,
 *     resetsAt: string,
 *     projectedNano: int,
 *     runsOutOn: string|null,
 *     unpricedCalls: int,
 *     warnsAt80: bool,
 *     model: string|null,
 *     priceSource: string,
 *     pricesAsOf: string|null,
 *     inactiveUnpriced: bool
 * }
 */
class BudgetAnswer
{
    /**
     * Where the price of a model no price list and no admin prices comes from
     */
    public const PRICE_SOURCE_NONE = 'none';

    /**
     * @param ModuleSettingsInterface $moduleSettings
     * @param ProviderModels $models
     * @param ModelPricesInterface $prices
     * @param BudgetSettingsInterface $budget
     * @param UtcTimes $times
     */
    public function __construct(
        private readonly ModuleSettingsInterface $moduleSettings,
        private readonly ProviderModels $models,
        private readonly ModelPricesInterface $prices,
        private readonly BudgetSettingsInterface $budget,
        private readonly UtcTimes $times
    ) {
    }

    /**
     * The budget block of a month
     *
     * @param MonthFigures $month
     * @return Budget
     * @throws InvalidDeclarationException When the selected provider's catalogue is declared wrong
     */
    public function of(MonthFigures $month): array
    {
        $writer = $this->moduleSettings->defaultProvider(Ability::Writing);
        $provider = $writer === '' ? $this->moduleSettings->defaultProvider(Ability::Conversation) : $writer;
        $model = $provider === '' ? '' : $this->models->defaultModel($provider);
        $quote = $model === '' ? null : $this->prices->priceOf($provider, $model);
        $source = $quote?->getSource();

        return [
            'spentNano' => $month->getSpentNano(),
            'budgetNano' => $month->getBudgetNano(),
            'policy' => $month->getPolicy()->value,
            'shareUsed' => $month->getShareUsed(),
            'resetsAt' => $this->times->ofStored($month->getResetsAt()),
            'projectedNano' => $month->getProjectedNano(),
            'runsOutOn' => $month->getRunsOutOn(),
            'unpricedCalls' => $month->getUnpriced(),
            'warnsAt80' => $this->budget->warnsAt80(),
            'model' => $model === '' ? null : $model,
            'priceSource' => $source === null ? self::PRICE_SOURCE_NONE : $source->value,
            'pricesAsOf' => $this->asOf($quote),
            'inactiveUnpriced' => $model !== '' && $quote === null,
        ];
    }

    /**
     * The date of the price list a catalogue price was read from; null for a manual price, none, or an undated list
     *
     * @param PriceQuoteInterface|null $quote
     * @return string|null `YYYY-MM-DD`
     */
    private function asOf(?PriceQuoteInterface $quote): ?string
    {
        if ($quote === null || $quote->getSource() !== PriceSource::Catalogue || $quote->getAsOf() === '') {
            return null;
        }

        return $quote->getAsOf();
    }
}
