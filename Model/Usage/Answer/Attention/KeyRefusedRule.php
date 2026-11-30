<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer\Attention;

/**
 * The writing provider refused its stored key: no feature it serves sends anything until a working key is saved, so
 * it beats a warning about money
 *
 * @phpstan-import-type Situation from AttentionRuleInterface
 */
class KeyRefusedRule implements AttentionRuleInterface
{
    /**
     * The strip's kind
     */
    public const KIND = 'key_refused';

    /**
     * @inheritDoc
     */
    public function getKind(): string
    {
        return self::KIND;
    }

    /**
     * @inheritDoc
     */
    public function getPriority(): int
    {
        return 20;
    }

    /**
     * @inheritDoc
     */
    public function applies(array $situation): bool
    {
        return $situation['keyRefused'];
    }
}
