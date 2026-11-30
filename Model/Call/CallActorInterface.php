<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Call;

/**
 * Who is making a call to a model right now, as the application knows it.
 *
 * The core reads this itself when it records a call; a consumer cannot hand it in, so a call cannot claim to have
 * been asked by someone else. Read at the moment of the call, never kept between calls.
 */
interface CallActorInterface
{
    /**
     * An admin user in an admin request
     */
    public const ADMIN = 'admin';

    /**
     * A cron run
     */
    public const CRON = 'cron';

    /**
     * A console command
     */
    public const CLI = 'cli';

    /**
     * Nobody the application can name
     */
    public const UNKNOWN = '';

    /**
     * Who is calling: one of the constants of this interface
     *
     * @return string
     */
    public function code(): string;

    /**
     * The admin user's id when an admin user is calling; null otherwise
     *
     * @return int|null
     */
    public function userId(): ?int;
}
