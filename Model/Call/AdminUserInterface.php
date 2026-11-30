<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

/**
 * The admin user signed in to the current admin request
 */
interface AdminUserInterface
{
    /**
     * The signed-in admin user's id; null when nobody is signed in
     *
     * Asked only in an admin request: elsewhere there is no admin session to read.
     *
     * @return int|null
     */
    public function id(): ?int;
}
