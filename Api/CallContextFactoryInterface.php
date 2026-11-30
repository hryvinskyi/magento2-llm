<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\CallContextInterface;

/**
 * Creates what a call is about, for DecisionMakerInterface::decide() and TextWriterInterface::write()
 *
 * @api
 */
interface CallContextFactoryInterface
{
    /**
     * A call's context with its subject cleaned as CallContextInterface describes; never refused
     *
     * @param string $subject
     * @return CallContextInterface
     */
    public function create(string $subject): CallContextInterface;
}
