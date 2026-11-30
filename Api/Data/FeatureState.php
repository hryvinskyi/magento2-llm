<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * Whether the next call for a feature would be sent now, and when not, what stops it.
 *
 * The checks run in the order a call runs them, and the first one that stops the call is the state:
 * - `available`: a call would be sent;
 * - `module_off`: the AI module is switched off, so every feature is;
 * - `feature_off`: the feature itself is switched off;
 * - `not_configured`: no provider, model or key can serve the feature, or the key is bound to another endpoint;
 * - `key_refused`: the provider refused the stored key on a call; nothing is sent to it until a key is saved, a
 *   connection test with the saved key passes, or another call to it is answered;
 * - `budget_paused`: the month's money budget is used up and pauses the feature's priced calls until the first
 *   instant of the next month, UTC;
 * - `daily_limit_reached`: the feature has spent the attempts of its daily limit; the count starts again at the
 *   next midnight, UTC.
 *
 * A consumer words each state with phrases of its own; none of them names a provider.
 *
 * @api
 */
enum FeatureState: string
{
    case Available = 'available';
    case ModuleOff = 'module_off';
    case FeatureOff = 'feature_off';
    case NotConfigured = 'not_configured';
    case KeyRefused = 'key_refused';
    case BudgetPaused = 'budget_paused';
    case DailyLimitReached = 'daily_limit_reached';

    /**
     * Whether a call for the feature would be sent now
     *
     * @return bool
     */
    public function isAvailable(): bool
    {
        return $this === self::Available;
    }
}
