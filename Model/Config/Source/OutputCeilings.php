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
 * How long an answer may be: the token counts a merchant may choose
 */
class OutputCeilings implements OptionSourceInterface
{
    /**
     * The token counts offered, smallest first
     */
    private const TOKENS = [200, 400, 800, 2048, 4096, 8192];

    /**
     * The options, smallest first
     *
     * @return list<array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        return array_map(
            static fn (int $tokens): array => ['value' => (string) $tokens, 'label' => __('%1 tokens', $tokens)],
            self::TOKENS
        );
    }
}
