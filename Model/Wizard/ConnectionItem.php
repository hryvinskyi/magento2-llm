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
 * The AI models wizard's `connection`: the provider, its endpoint and key, saved together by this module's own
 * endpoint rather than as the wizard's settings.
 *
 * A provider's settings live at paths that exist per provider, and a key is bound to the endpoint saved in the same
 * request: saved apart from its endpoint, it would be bound to the wrong address. So the connection is one item,
 * written in one section write, and tested through its `test` endpoint before it is saved.
 */
class ConnectionItem implements DraftItemProviderInterface
{
    /**
     * The item's id
     */
    public const ID = 'connection';

    /**
     * The access rule of the item and of its endpoints
     */
    public const ACL_RESOURCE = 'Hryvinskyi_Llm::setup';

    /**
     * The endpoint that saves the connection
     */
    public const SAVE_ROUTE = 'hryvinskyi_llm/wizard/saveConnection';

    /**
     * The endpoint that tests a connection without saving it
     */
    public const TEST_ROUTE = 'hryvinskyi_llm/wizard/test';

    /**
     * @param ConnectionSliceInterface $slice
     */
    public function __construct(
        private readonly ConnectionSliceInterface $slice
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
        return ['save' => self::SAVE_ROUTE, 'test' => self::TEST_ROUTE];
    }

    /**
     * @inheritDoc
     */
    public function state(): array
    {
        return $this->slice->build();
    }
}
