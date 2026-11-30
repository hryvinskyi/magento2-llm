<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Backend;

use Hryvinskyi\Llm\Model\Settings\ThresholdRules;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;

/**
 * The backend model of both decision thresholds, `…/yes_at` and `…/no_at` of one group.
 *
 * A save is refused unless both are numbers and 0 ≤ no < yes ≤ 1. The value being saved is checked against its
 * sibling as it was submitted with it; a sibling submitted to fall back to its default counts as that default; a
 * sibling not submitted at all (a console command saving one path) counts as stored.
 */
class Thresholds extends Value
{
    public const YES_AT = 'yes_at';
    public const NO_AT = 'no_at';

    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param ThresholdRules $thresholdRules
     * @param AbstractResource|null $resource
     * @param AbstractDb<\Magento\Framework\DataObject>|null $resourceCollection
     * @param array<string,mixed> $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        private readonly ThresholdRules $thresholdRules,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Refuse a pair that is not usable
     *
     * @return $this
     * @throws LocalizedException
     */
    public function beforeSave()
    {
        $path = $this->getData('path');
        $path = is_string($path) ? $path : '';
        $group = substr($path, 0, (int) strrpos($path, '/'));
        $values = [
            self::YES_AT => $this->siblingValue($group, self::YES_AT),
            self::NO_AT => $this->siblingValue($group, self::NO_AT),
        ];
        $values[substr($path, strlen($group) + 1)] = $this->asString($this->getData('value'));

        if ($this->thresholdRules->pair($values[self::YES_AT], $values[self::NO_AT]) === null) {
            throw new LocalizedException(
                __('The thresholds must be numbers from 0 to 1, with "Yes at or above" higher than "No at or below".')
            );
        }

        return parent::beforeSave();
    }

    /**
     * A threshold as submitted with the value being saved, else as stored
     *
     * @param string $group
     * @param string $field
     * @return string
     */
    private function siblingValue(string $group, string $field): string
    {
        $submitted = $this->getData('fieldset_data');
        if (is_array($submitted) && array_key_exists($field, $submitted)) {
            return $submitted[$field] === null
                ? (string) ($field === self::YES_AT ? ThresholdRules::DEFAULT_YES_AT : ThresholdRules::DEFAULT_NO_AT)
                : $this->asString($submitted[$field]);
        }

        return $this->asString($this->_config->getValue($group . '/' . $field));
    }

    /**
     * A scalar as a string; anything else as empty
     *
     * @param mixed $value
     * @return string
     */
    private function asString(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
