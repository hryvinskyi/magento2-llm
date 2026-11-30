<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Price;

use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Model\Settings\ProviderSettingsInterface;
use Psr\Log\LoggerInterface;

/**
 * The manual prices a provider's settings hold, read leniently.
 *
 * The rows are read each time they are asked for. A stored value that is not rows, and a row that breaks a rule a
 * save applies (a value edited by hand), is left out; the other rows stand. Such a value is logged once per
 * provider for as long as this reader lives — one request — naming the provider and how many rows were left out,
 * never a row's content.
 */
class ManualPriceRows
{
    /**
     * @var array<string, true> the providers whose unusable rows were logged
     */
    private array $logged = [];

    /**
     * @param ProviderSettingsInterface $settings
     * @param ManualPriceRules $rules
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ProviderSettingsInterface $settings,
        private readonly ManualPriceRules $rules,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The usable manual prices of a provider, by model id
     *
     * @param string $providerCode
     * @return array<string, ModelPriceInterface>
     */
    public function forProvider(string $providerCode): array
    {
        $rows = $this->settings->manualPriceRows($providerCode);
        if ($rows === null) {
            $this->logOnce($providerCode, 'The manual prices of an AI provider cannot be read and are ignored.', []);

            return [];
        }
        $reading = $this->rules->prices($rows);
        if ($reading['ignored'] > 0) {
            $this->logOnce(
                $providerCode,
                'Manual prices of an AI provider that break the rules are ignored.',
                ['ignored_rows' => $reading['ignored']]
            );
        }

        return $reading['prices'];
    }

    /**
     * Log a warning about a provider's stored rows, the first time only
     *
     * @param string $providerCode
     * @param string $message
     * @param array<string,int> $context
     * @return void
     */
    private function logOnce(string $providerCode, string $message, array $context): void
    {
        if (isset($this->logged[$providerCode])) {
            return;
        }
        $this->logged[$providerCode] = true;
        $this->logger->warning($message, ['provider' => $providerCode] + $context);
    }
}
