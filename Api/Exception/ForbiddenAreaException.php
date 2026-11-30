<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Exception;

/**
 * A language model was asked from a storefront or web API request.
 *
 * A programming error, never an expected refusal: a request a visitor or an API client can trigger must not wait
 * on a call to another company's service, nor spend the store's daily limit. Asking belongs in the admin, a cron
 * job or a console command. The message is plain English for a log and is never translated or shown to a shopper.
 *
 * @api
 */
class ForbiddenAreaException extends \LogicException
{
    public const REASON = 'forbidden_area';

    /**
     * @param string $area the application area the call was made in
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly string $area,
        ?\Throwable $previous = null
    ) {
        parent::__construct(
            sprintf(
                'A language model cannot be asked in the "%s" area: ask from the admin, a cron job or a console '
                . 'command.',
                $area
            ),
            0,
            $previous
        );
    }

    /**
     * The machine-readable reason
     *
     * @return string
     */
    public function getReason(): string
    {
        return self::REASON;
    }

    /**
     * The application area the call was made in
     *
     * @return string
     */
    public function getArea(): string
    {
        return $this->area;
    }
}
