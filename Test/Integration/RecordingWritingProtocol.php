<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;

/**
 * A writing adapter for the tests: it sends nothing, answers every request with a short text in the connection's
 * model, and keeps what reached it — the connection's model and timeout, and the request's output cap.
 */
class RecordingWritingProtocol implements WritingProtocolInterface
{
    /**
     * @var int
     */
    public int $calls = 0;

    /**
     * @var string
     */
    public string $lastModel = '';

    /**
     * @var int
     */
    public int $lastTimeoutSeconds = -1;

    /**
     * @var int
     */
    public int $lastMaxOutputTokens = -1;

    /**
     * @param WritingResultFactoryInterface $results
     * @param UsageFactoryInterface $usages
     */
    public function __construct(
        private readonly WritingResultFactoryInterface $results,
        private readonly UsageFactoryInterface $usages
    ) {
    }

    /**
     * @inheritDoc
     */
    public function write(ConnectionInterface $connection, WritingRequestInterface $request): WritingResultInterface
    {
        $this->calls++;
        $this->lastModel = $connection->getModel();
        $this->lastTimeoutSeconds = $connection->getTimeoutSeconds();
        $this->lastMaxOutputTokens = $request->getMaxOutputTokens();

        return $this->results->answered(
            'A short answer.',
            null,
            $this->usages->create(10, 5),
            $connection->getProvider()->getCode(),
            $connection->getModel()
        );
    }
}
