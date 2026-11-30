<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Area;

use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;

/**
 * Where a call to a language model may be made: never in a request a visitor or an API client triggers.
 *
 * The decision maker and the text writer ask this before anything else, so a call from the wrong place fails the
 * same way whatever else is wrong with it.
 *
 * The area is the one the application reports at the moment of the call. An admin or cron run that emulates the
 * storefront (to render a store's email, for one) reports the storefront for as long as the emulation lasts, and
 * a call made inside it is refused. A caller asks outside the emulation: before it starts or after it ends.
 */
interface CallAreaInterface
{
    /**
     * Refuse a call made in a storefront or web API request
     *
     * @return void
     * @throws ForbiddenAreaException
     */
    public function assertAllowed(): void;
}
