<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Model\Wizard\FeaturesItem;
use Magento\Framework\AuthorizationInterface;

/**
 * Who may do what on the Usage page: viewing it, its requests and their texts takes the usage rule; switching a
 * feature on or off from it takes the setup rule, the same one the setup wizard's features need
 *
 * The texts a request sent and got back hold store data, never a credential (the journal redacts those), so the usage
 * rule is enough to read them.
 */
class UsageAccess
{
    /**
     * The access rule of the page, its read endpoints and the texts of its requests
     */
    public const VIEW_RESOURCE = 'Hryvinskyi_Llm::usage';

    /**
     * The access rule of switching a feature on or off
     */
    public const SWITCH_RESOURCE = FeaturesItem::ACL_RESOURCE;

    /**
     * @param AuthorizationInterface $authorization
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * Whether the signed-in user may switch features on and off from the page
     *
     * @return bool
     */
    public function maySwitchFeatures(): bool
    {
        return $this->authorization->isAllowed(self::SWITCH_RESOURCE);
    }
}
