<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Backend;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Price\ManualPriceRefusal;
use Hryvinskyi\Llm\Model\Price\ManualPriceRefusedException;
use Hryvinskyi\Llm\Model\Price\ManualPriceRules;
use Hryvinskyi\Llm\Model\Settings\ProviderPaths;
use Magento\Config\Model\Config\Backend\Serialized\ArraySerialized;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Phrase;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * The backend model of a provider's manual prices, `hryvinskyi_llm/provider_<code>/manual_prices`.
 *
 * A module that ships a provider declares this class on its manual prices field, with the frontend model
 * `Hryvinskyi\Llm\Block\Adminhtml\Form\Field\ManualPrices`. The rows are kept as the platform's serialized array
 * field keeps them, without the empty ones; a save that breaks a rule of ManualPriceRules is refused with a message
 * naming the row. The provider is the one whose group the field is in.
 *
 * @api
 */
class ManualPrices extends ArraySerialized
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param ManualPriceRules $rules
     * @param ProviderPaths $paths
     * @param AbstractResource|null $resource
     * @param AbstractDb<\Magento\Framework\DataObject>|null $resourceCollection
     * @param array<string,mixed> $data
     * @param Json|null $serializer
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly ManualPriceRules $rules,
        private readonly ProviderPaths $paths,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = [],
        ?Json $serializer = null
    ) {
        parent::__construct(
            $context,
            $registry,
            $config,
            $cacheTypeList,
            $resource,
            $resourceCollection,
            $data,
            $serializer
        );
    }

    /**
     * Refuse rows that break a rule; keep the others, without the empty ones
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = $this->getData('value');
        $rows = is_array($value) ? $value : [];
        $path = $this->getData('path');
        $providerCode = $this->paths->providerCodeOf(is_string($path) ? $path : '');
        if ($providerCode === null) {
            throw new LocalizedException(__('These prices belong to no AI provider, so they were not saved.'));
        }
        try {
            $this->setData('value', $this->rules->checked($providerCode, $rows));
        } catch (ManualPriceRefusedException $exception) {
            throw new LocalizedException($this->refusal($exception), $exception);
        } catch (InvalidDeclarationException $exception) {
            throw new LocalizedException(
                __('The price list of this provider is declared wrong, so the prices were not saved.'),
                $exception
            );
        }

        return parent::beforeSave();
    }

    /**
     * What the merchant reads when the rows are refused
     *
     * @param ManualPriceRefusedException $exception
     * @return Phrase
     */
    private function refusal(ManualPriceRefusedException $exception): Phrase
    {
        $row = $exception->getRow();
        $model = $exception->getModel();

        return match ($exception->getReason()) {
            ManualPriceRefusal::TooManyRows => __('Enter at most %1 manual prices.', ManualPriceRules::MAX_ROWS),
            ManualPriceRefusal::ModelId => __(
                'Row %1: enter a model ID of letters, digits and . _ : / - only (at most 128 characters).',
                $row
            ),
            ManualPriceRefusal::BothPrices => __('Row %1: enter both the input and the output price.', $row),
            ManualPriceRefusal::Price => __(
                'Row %1: enter each price as US dollars per million tokens, such as 1.25 (up to three decimals).',
                $row
            ),
            ManualPriceRefusal::PriceTooHigh => __(
                'Row %1: a price is at most %2 US dollars per million tokens.',
                $row,
                ManualPriceRules::MAX_DOLLARS_PER_MILLION
            ),
            ManualPriceRefusal::Duplicate => __('Row %1: %2 already has a price in an earlier row.', $row, $model),
            ManualPriceRefusal::CataloguePriced => __(
                'Row %1: %2 - this model\'s price comes from the provider\'s price list.',
                $row,
                $model
            ),
        };
    }
}
