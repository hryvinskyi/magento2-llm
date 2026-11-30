<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;

/**
 * One journal line as the admin reads it, without its texts.
 *
 * Built through UsageFiguresFactoryInterface from a line the journal wrote, so every value already held the rules
 * of a call record when it was written.
 */
class CallLine
{
    /**
     * @param int $callId
     * @param string $createdAt
     * @param string $featureKey
     * @param string $providerCode
     * @param string $model
     * @param Outcome $outcome
     * @param string $reason
     * @param int $inputTokens
     * @param int $outputTokens
     * @param int $durationMs
     * @param bool $costEstimated
     * @param string $actor
     * @param string $subject
     * @param int|null $costNano
     * @param PriceSource|null $costSource
     * @param int|null $actorUserId
     */
    public function __construct(
        private readonly int $callId,
        private readonly string $createdAt,
        private readonly string $featureKey,
        private readonly string $providerCode,
        private readonly string $model,
        private readonly Outcome $outcome,
        private readonly string $reason,
        private readonly int $inputTokens,
        private readonly int $outputTokens,
        private readonly int $durationMs,
        private readonly bool $costEstimated,
        private readonly string $actor,
        private readonly string $subject,
        private readonly ?int $costNano = null,
        private readonly ?PriceSource $costSource = null,
        private readonly ?int $actorUserId = null
    ) {
    }

    /**
     * The line's id; a later line has a higher one
     *
     * @return int
     */
    public function getCallId(): int
    {
        return $this->callId;
    }

    /**
     * When the line was written, UTC `YYYY-MM-DD HH:MM:SS`
     *
     * @return string
     */
    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    /**
     * The feature the call was made for
     *
     * @return string
     */
    public function getFeatureKey(): string
    {
        return $this->featureKey;
    }

    /**
     * The provider the call went to; empty when not known
     *
     * @return string
     */
    public function getProviderCode(): string
    {
        return $this->providerCode;
    }

    /**
     * The model asked; empty when not known
     *
     * @return string
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * How the call ended
     *
     * @return Outcome
     */
    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    /**
     * Why it was not answered, as a code; empty when it was or no code applies
     *
     * @return string
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * Tokens of what was sent
     *
     * @return int
     */
    public function getInputTokens(): int
    {
        return $this->inputTokens;
    }

    /**
     * Tokens of what came back
     *
     * @return int
     */
    public function getOutputTokens(): int
    {
        return $this->outputTokens;
    }

    /**
     * How long the call took, in milliseconds
     *
     * @return int
     */
    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    /**
     * Whether the cost was estimated from what was sent
     *
     * @return bool
     */
    public function isCostEstimated(): bool
    {
        return $this->costEstimated;
    }

    /**
     * Who asked: admin, cron or cli; empty when the application could not name anyone
     *
     * @return string
     */
    public function getActor(): string
    {
        return $this->actor;
    }

    /**
     * What the call was about, as the feature labelled it; empty when it did not say
     *
     * @return string
     */
    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * What the call cost in billionths of a US dollar at the price it had; null when not priced
     *
     * @return int|null
     */
    public function getCostNano(): ?int
    {
        return $this->costNano;
    }

    /**
     * Where the price came from: the catalogue or the admin's manual price; null when not priced
     *
     * @return PriceSource|null
     */
    public function getCostSource(): ?PriceSource
    {
        return $this->costSource;
    }

    /**
     * The admin user who asked; null when not asked by a signed-in admin user
     *
     * @return int|null
     */
    public function getActorUserId(): ?int
    {
        return $this->actorUserId;
    }
}
