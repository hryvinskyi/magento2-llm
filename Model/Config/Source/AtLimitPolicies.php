<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Source;

use Hryvinskyi\Llm\Model\Money\AtLimitPolicy;
use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * What happens when the monthly budget is used up: the policies a merchant may choose, pause first
 */
class AtLimitPolicies implements OptionSourceInterface
{
    /**
     * The options, pause first
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => AtLimitPolicy::Pause->value, 'label' => __('Pause the features until next month')],
            ['value' => AtLimitPolicy::Warn->value, 'label' => __('Keep working and warn')],
        ];
    }
}
