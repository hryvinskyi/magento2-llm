<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * What one call spent, every count 0 or more; built through UsageFactoryInterface
 */
class Usage implements UsageInterface
{
    /**
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $requests
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly int $inputTokens,
        private readonly int $outputTokens,
        private readonly int $requests = 1
    ) {
        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_USAGE,
                sprintf('Token counts are 0 or more; got %d in, %d out.', $inputTokens, $outputTokens)
            );
        }
        if ($requests < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_USAGE,
                sprintf('The count of requests is 0 or more; got %d.', $requests)
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getInputTokens(): int
    {
        return $this->inputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getOutputTokens(): int
    {
        return $this->outputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getRequests(): int
    {
        return $this->requests;
    }
}
