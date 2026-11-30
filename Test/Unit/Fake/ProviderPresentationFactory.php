<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Model\Data\ProviderPresentation;

/**
 * Builds real provider presentations without the object manager
 */
class ProviderPresentationFactory implements ProviderPresentationFactoryInterface
{
    public function create(
        string $description = '',
        string $icon = ProviderPresentationInterface::DEFAULT_ICON,
        string $keyHint = '',
        string $consoleHint = '',
        int $sortOrder = 0
    ): ProviderPresentationInterface {
        return new ProviderPresentation($description, $icon, $keyHint, $consoleHint, $sortOrder);
    }
}
