<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Data\Outcome;

/**
 * A provider's newest journal line; an outcome the module does not know reads as `failed`
 */
class ProviderActivity implements ProviderActivityInterface
{
    /**
     * @param CallLogStoreInterface $store
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly CallLogStoreInterface $store,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * @inheritDoc
     */
    public function lastCall(string $providerCode): ?LastCall
    {
        $row = $this->store->lastOf($providerCode);
        if ($row === null) {
            return null;
        }

        return $this->figures->lastCall($row['created_at'], Outcome::tryFrom($row['outcome']) ?? Outcome::Failed);
    }
}
