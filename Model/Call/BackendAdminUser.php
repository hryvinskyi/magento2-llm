<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

use Magento\Backend\Model\Auth\Session;

/**
 * The signed-in admin user, read from the admin session.
 *
 * The session is injected as its proxy, so it is started only when an admin request asks who is signed in, never
 * in a cron run or a console command.
 */
class BackendAdminUser implements AdminUserInterface
{
    /**
     * @param Session $adminSession
     */
    public function __construct(
        private readonly Session $adminSession
    ) {
    }

    /**
     * @inheritDoc
     */
    public function id(): ?int
    {
        $id = $this->adminSession->getUser()?->getId();
        if (!is_numeric($id)) {
            return null;
        }
        $id = (int) $id;

        return $id > 0 ? $id : null;
    }
}
