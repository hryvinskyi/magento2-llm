<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Magento\Framework\Exception\LocalizedException;

/**
 * When a provider was last sent a call, for "last request 2 minutes ago"
 */
interface ProviderActivityInterface
{
    /**
     * The provider's newest call that got as far as it; null when the journal holds none
     *
     * @param string $providerCode
     * @return LastCall|null
     * @throws LocalizedException when the journal cannot be reached
     */
    public function lastCall(string $providerCode): ?LastCall;
}
