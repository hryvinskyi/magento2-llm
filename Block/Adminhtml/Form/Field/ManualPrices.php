<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Block\Adminhtml\Form\Field;

use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;

/**
 * The frontend model of a provider's manual prices: one row per model, with its input and output price in US
 * dollars per million tokens.
 *
 * A module that ships a provider declares this class on its manual prices field, with the backend model
 * `Hryvinskyi\Llm\Model\Config\Backend\ManualPrices`, which checks every row when the field is saved. The column
 * keys are the ones ManualPriceRules reads.
 *
 * @api
 */
class ManualPrices extends AbstractFieldArray
{
    /**
     * The columns and the button
     *
     * @return void
     */
    protected function _prepareToRender()
    {
        $this->addColumn(ManualPriceRules::COLUMN_MODEL, [
            'label' => __('Model ID'),
            'class' => 'input-text required-entry',
        ]);
        $this->addColumn(ManualPriceRules::COLUMN_PRICE_IN, [
            'label' => __('Input, US dollars per million tokens'),
            'class' => 'input-text required-entry validate-zero-or-greater',
        ]);
        $this->addColumn(ManualPriceRules::COLUMN_PRICE_OUT, [
            'label' => __('Output, US dollars per million tokens'),
            'class' => 'input-text required-entry validate-zero-or-greater',
        ]);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add a price')->render();
    }
}
