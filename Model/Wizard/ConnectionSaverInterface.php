<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;

/**
 * Saves the setup wizard's connection: the module switched on, the provider as the default of both abilities, and
 * that provider's endpoint, key, models and the manual prices of those models as given — all in one section write,
 * so every field runs its own save rules and a key is bound to the endpoint saved beside it.
 *
 * Safe to repeat: every value is stored at its own path, so the same request sent twice leaves the same rows.
 *
 * @phpstan-import-type SaveRequest from ConnectionRequestReader
 */
interface ConnectionSaverInterface
{
    /**
     * The provider is not one that writes
     */
    public const REASON_NOT_WRITING = 'not_writing_provider';

    /**
     * The endpoint is not an endpoint
     */
    public const REASON_ENDPOINT = 'invalid_endpoint';

    /**
     * An endpoint was sent for a provider whose endpoint is not the merchant's to set
     */
    public const REASON_ENDPOINT_NOT_TAKEN = 'endpoint_not_taken';

    /**
     * A key was sent for a provider that needs an endpoint, and there is none to bind the key to
     */
    public const REASON_ENDPOINT_REQUIRED = 'endpoint_required';

    /**
     * The key sent is empty
     */
    public const REASON_CREDENTIAL = 'empty_credential';

    /**
     * A model is not a model name, or is the key typed beside it
     */
    public const REASON_MODEL = 'invalid_model';

    /**
     * The stronger model is the default model
     */
    public const REASON_SAME_MODELS = 'same_models';

    /**
     * A manual price is not one: not for the default or the stronger model, not both prices or neither, not a price
     * of the field's grammar, or for a model the provider's catalogue prices
     */
    public const REASON_PRICES = 'invalid_prices';

    /**
     * Manual prices were sent though the deployment fixes the provider's manual prices
     */
    public const REASON_PRICES_LOCKED = 'prices_locked';

    /**
     * A key was sent though the deployment fixes the key
     */
    public const REASON_CREDENTIAL_LOCKED = 'credential_locked';

    /**
     * An endpoint was sent though the deployment fixes the endpoint
     */
    public const REASON_ENDPOINT_LOCKED = 'endpoint_locked';

    /**
     * A model was sent though the deployment fixes it
     */
    public const REASON_MODEL_LOCKED = 'model_locked';

    /**
     * The deployment fixes the module's switch or a default provider to another value than the save needs
     */
    public const REASON_SETTING_LOCKED = 'setting_locked';

    /**
     * A field's own save rule refused its value
     */
    public const REASON_REFUSED = 'refused_by_setting';

    /**
     * Save the connection
     *
     * @param SaveRequest $request
     * @return void
     * @throws InvalidWizardRequestException When the request is refused; nothing is written then
     * @throws \Exception When the save fails for another reason
     */
    public function save(#[\SensitiveParameter] array $request): void;
}
