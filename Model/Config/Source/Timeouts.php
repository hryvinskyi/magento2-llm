<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;

/**
 * How long a call may wait for its answer: the seconds a merchant may choose
 */
class Timeouts implements OptionSourceInterface
{
    /**
     * The seconds offered, shortest first
     */
    private const SECONDS = [10, 20, 60];

    /**
     * The options, shortest first
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        return array_map(
            static fn (int $seconds): array => ['value' => (string) $seconds, 'label' => __('%1 seconds', $seconds)],
            self::SECONDS
        );
    }
}
