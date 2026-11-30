<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Area;

use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Exception\LocalizedException;

/**
 * The application's area decides: the storefront, the REST and SOAP web APIs and GraphQL are refused; the admin,
 * cron and a process that set no area (a console command) may call.
 *
 * The area is the one the application reports at the moment of the call. A request in an allowed area that
 * emulates the storefront (rendering a store's email, for one) reports the storefront for that time and is
 * refused: the rule errs on the side of not sending, and the caller asks outside the emulation.
 */
class ApplicationCallArea implements CallAreaInterface
{
    /**
     * The areas a visitor or an API client reaches
     */
    private const FORBIDDEN = [
        Area::AREA_FRONTEND => true,
        Area::AREA_WEBAPI_REST => true,
        Area::AREA_WEBAPI_SOAP => true,
        Area::AREA_GRAPHQL => true,
    ];

    /**
     * @param State $appState
     */
    public function __construct(
        private readonly State $appState
    ) {
    }

    /**
     * @inheritDoc
     */
    public function assertAllowed(): void
    {
        try {
            $area = $this->appState->getAreaCode();
        } catch (LocalizedException) {
            return;
        }
        if (isset(self::FORBIDDEN[$area])) {
            throw new ForbiddenAreaException($area);
        }
    }
}
