<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Model\Connection\ConnectionTestResult;

/**
 * Builds real connection test results without the object manager
 */
class ConnectionTestResultFactory implements ConnectionTestResultFactoryInterface
{
    public function create(
        ConnectionTestReason $reason,
        ?ConnectionRefusal $refusal = null,
        array $models = [],
        bool $listed = false,
        string $origin = ''
    ): ConnectionTestResultInterface {
        return new ConnectionTestResult($reason, $models, $listed, $origin, $refusal);
    }
}
