<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Model\Journal\CallRecord;

/**
 * Builds real call records without the object manager
 */
class CallRecordFactory implements CallRecordFactoryInterface
{
    public function create(
        string $featureKey,
        Ability $ability,
        Outcome $outcome,
        UsageInterface $usage,
        int $durationMs,
        string $providerCode = '',
        string $model = '',
        string $reason = '',
        bool $estimated = false,
        ?string $requestText = null,
        ?string $answerText = null,
        ?int $costNano = null,
        bool $costEstimated = false,
        ?PriceSource $costSource = null,
        string $actor = '',
        ?int $actorUserId = null,
        string $subject = ''
    ): CallRecordInterface {
        return new CallRecord(
            $featureKey,
            $ability,
            $outcome,
            $usage,
            $durationMs,
            $providerCode,
            $model,
            $reason,
            $estimated,
            $requestText,
            $answerText,
            $costNano,
            $costEstimated,
            $costSource,
            $actor,
            $actorUserId,
            $subject
        );
    }
}
