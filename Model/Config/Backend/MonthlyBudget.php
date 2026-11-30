<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Backend;

use Hryvinskyi\Llm\Model\Money\BudgetAmount;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * The backend model of the monthly budget, `hryvinskyi_llm/limits/monthly_budget`.
 *
 * Empty is no budget. Anything else must be an amount of US dollars BudgetAmount reads (one to seven digits,
 * optionally a point and one or two more: at most 9999999.99), and is stored without the spaces around it; any
 * other text is refused with a message, so what is stored is always what the budget reads.
 */
class MonthlyBudget extends Value
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param BudgetAmount $amounts
     * @param AbstractResource|null $resource
     * @param AbstractDb<\Magento\Framework\DataObject>|null $resourceCollection
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly BudgetAmount $amounts,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Refuse a budget that is not an amount; store it trimmed
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $value = $this->getData('value');
        $budget = is_scalar($value) ? trim((string) $value) : '';
        if ($budget !== '' && $this->amounts->nanoOf($budget) === null) {
            throw new LocalizedException(
                __(
                    'Enter the monthly budget in US dollars, such as 5 or 12.50, up to 9999999.99; '
                    . 'leave it empty for no budget.'
                )
            );
        }
        $this->setData('value', $budget);

        return parent::beforeSave();
    }
}
