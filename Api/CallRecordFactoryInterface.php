<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Creates call records
 *
 * @api
 */
interface CallRecordFactoryInterface
{
    /**
     * One call that got as far as a provider
     *
     * A text longer than CallRecordInterface::MAX_TEXT_BYTES, and a subject longer than
     * CallRecordInterface::MAX_SUBJECT_CHARS, is cut, never refused.
     *
     * @param string $featureKey
     * @param Ability $ability
     * @param Outcome $outcome
     * @param UsageInterface $usage
     * @param int $durationMs
     * @param string $providerCode
     * @param string $model
     * @param string $reason a code, empty for an answered call
     * @param bool $estimated
     * @param string|null $requestText
     * @param string|null $answerText
     * @param int|null $costNano billionths of a US dollar; null when the call was not priced
     * @param bool $costEstimated
     * @param PriceSource|null $costSource null exactly when the cost is null
     * @param string $actor who asked, matching CallRecordInterface::ACTOR_PATTERN; empty for nobody named
     * @param int|null $actorUserId the admin user who asked; null for none
     * @param string $subject what the call was about, one line of text
     * @return CallRecordInterface
     * @throws InvalidRequestException when a value breaks a rule of CallRecordInterface
     */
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
    ): CallRecordInterface;
}
