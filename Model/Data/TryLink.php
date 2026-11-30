<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\TryLinkInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Where a feature can be tried, valid by construction; built through TryLinkFactoryInterface
 */
class TryLink implements TryLinkInterface
{
    /**
     * @param string $route
     * @param string $label
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly string $route,
        private readonly string $label
    ) {
        if (preg_match(self::ROUTE_PATTERN, $route) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ROUTE,
                'A try route is an admin route path, front/controller/action.'
            );
        }
        if (trim($label) === '') {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ROUTE,
                'A try route needs a label.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getRoute(): string
    {
        return $this->route;
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return $this->label;
    }
}
