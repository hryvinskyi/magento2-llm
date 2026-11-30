<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Api\Data\ModelTier;

/**
 * Reads what the wizard's features endpoint is sent: `{"features": [{"key", "enabled", "tier", "dailyLimit"}]}`.
 *
 * The key is text, `enabled` a boolean, the tier one of the tiers' values and the daily limit a whole number, or null
 * (or left out) to keep the stored one. Anything of another shape is refused as `features`; whether the feature is
 * registered and the limit within its range are the saver's questions.
 *
 * @phpstan-type FeatureRequest array{key: string, enabled: bool, tier: ModelTier, dailyLimit: int|null}
 */
class FeaturesRequestReader
{
    /**
     * The body is not a list of features of the agreed shape
     */
    public const REASON_FEATURES = 'features';

    /**
     * The features the body sends, in its order
     *
     * @param array<mixed> $body
     * @return list<FeatureRequest>
     * @throws InvalidWizardRequestException
     */
    public function read(array $body): array
    {
        $features = $body['features'] ?? null;
        if (!is_array($features) || !array_is_list($features)) {
            $this->refuse('The request sends no list of features.');
        }

        return array_map(fn (mixed $feature): array => $this->feature($feature), $features);
    }

    /**
     * One feature sent
     *
     * @param mixed $feature
     * @return FeatureRequest
     * @throws InvalidWizardRequestException
     */
    private function feature(mixed $feature): array
    {
        if (!is_array($feature)) {
            $this->refuse('A feature is not an object.');
        }
        $key = $feature['key'] ?? null;
        $enabled = $feature['enabled'] ?? null;
        $tier = is_string($feature['tier'] ?? null) ? ModelTier::tryFrom($feature['tier']) : null;
        $limit = $feature['dailyLimit'] ?? null;
        if (!is_string($key) || !is_bool($enabled) || $tier === null || ($limit !== null && !is_int($limit))) {
            $this->refuse('A feature has no key, no on or off, no tier, or a daily limit that is not a whole number.');
        }

        return ['key' => $key, 'enabled' => $enabled, 'tier' => $tier, 'dailyLimit' => $limit];
    }

    /**
     * Refuse the body
     *
     * @param string $why
     * @return never
     * @throws InvalidWizardRequestException
     */
    private function refuse(string $why): never
    {
        throw new InvalidWizardRequestException(self::REASON_FEATURES, $why);
    }
}
