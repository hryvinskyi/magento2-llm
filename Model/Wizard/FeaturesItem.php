<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\DraftItemProviderInterface;

/**
 * The AI models wizard's `features`: whether each registered feature is on, which of the provider's models it asks
 * for and how many attempts it gets a day, saved by this module's own endpoint into the feature settings.
 *
 * Feature settings are rows of their own, keyed by feature key, not configuration values: so they are an item, and
 * a provider and a model the configuration page pinned a feature to stay as stored when the wizard saves it.
 */
class FeaturesItem implements DraftItemProviderInterface
{
    /**
     * The item's id
     */
    public const ID = 'features';

    /**
     * The access rule of the item and of its endpoints
     */
    public const ACL_RESOURCE = 'Hryvinskyi_Llm::setup';

    /**
     * The endpoint that saves the features' settings
     */
    public const SAVE_ROUTE = 'hryvinskyi_llm/wizard/saveFeatures';

    /**
     * @param FeaturesSlice $slice
     */
    public function __construct(
        private readonly FeaturesSlice $slice
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return self::ID;
    }

    /**
     * @inheritDoc
     */
    public function getAclResource(): string
    {
        return self::ACL_RESOURCE;
    }

    /**
     * @inheritDoc
     */
    public function getEndpoints(): array
    {
        return ['save' => self::SAVE_ROUTE];
    }

    /**
     * @inheritDoc
     */
    public function state(): array
    {
        return $this->slice->build();
    }
}
