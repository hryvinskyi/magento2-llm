<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterfaceFactory;

/**
 * Creates connection test results through the factory Magento generates for ConnectionTestResultInterface.
 *
 * A result without a refusal leaves it out rather than passing null: the compiled object manager reads a null
 * handed to an enum-typed parameter as "not given".
 */
class ConnectionTestResultFactoryAdapter implements ConnectionTestResultFactoryInterface
{
    /**
     * @param ConnectionTestResultInterfaceFactory $resultFactory
     */
    public function __construct(
        private readonly ConnectionTestResultInterfaceFactory $resultFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        ConnectionTestReason $reason,
        ?ConnectionRefusal $refusal = null,
        array $models = [],
        bool $listed = false,
        string $origin = ''
    ): ConnectionTestResultInterface {
        $arguments = ['reason' => $reason, 'models' => $models, 'listed' => $listed, 'origin' => $origin];
        if ($refusal !== null) {
            $arguments['refusal'] = $refusal;
        }

        return $this->resultFactory->create($arguments);
    }
}
