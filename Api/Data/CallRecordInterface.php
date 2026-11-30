<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Data;

/**
 * One call that got as far as a provider: who asked, who answered, what it cost and how it ended.
 *
 * A call that never tried (the feature is off, not configured or over its daily limit) is not a record: its outcome
 * is the feature's status, not a line per question. Immutable and valid by construction:
 * - the feature key matches FeatureInterface::KEY_PATTERN;
 * - the outcome is one of a call that was tried: answered, timed_out, failed, malformed or refused;
 * - the provider code is empty or matches ProviderInterface::CODE_PATTERN, and an answered call names one; the
 *   model is empty or matches ProviderInterface::MODEL_PATTERN;
 * - the reason is empty or matches REASON_PATTERN, and an answered call has none. It is a code (a transport
 *   failure's value, a refusal's), never a sentence that came from outside;
 * - the requests fit MAX_REQUESTS and the token counts and the duration fit MAX_COUNT;
 * - each text is at most MAX_TEXT_BYTES bytes: a longer one is cut at a character boundary and ends with
 *   TEXT_CUT_MARK;
 * - the cost is null exactly when its source is null (the call was not priced); a cost is 0 or more, in billionths of
 *   a US dollar, and only a cost that is known can be an estimate;
 * - the actor is empty or matches ACTOR_PATTERN; a user id is from 1 to MAX_COUNT and comes only with an actor;
 * - the subject is one line of UTF-8 text without control characters, at most MAX_SUBJECT_CHARS characters: a
 *   longer one is cut at a character boundary and ends with TEXT_CUT_MARK.
 * Who asked is read by the core at the moment of the call, never handed in by the consumer; what the call was about
 * is the consumer's own label (CallContextInterface).
 * The cost is the price the call had when it was made: a later change of a price never changes a record.
 * A record carries no credential.
 *
 * @api
 */
interface CallRecordInterface
{
    /**
     * Grammar of the reason: the grammar of every reason code, Outcome::REASON_PATTERN
     */
    public const REASON_PATTERN = Outcome::REASON_PATTERN;
    public const MAX_TEXT_BYTES = 65535;
    public const TEXT_CUT_MARK = '…';
    public const MAX_REQUESTS = 65535;
    public const MAX_COUNT = 4294967295;
    public const MAX_SUBJECT_CHARS = 255;

    /**
     * Grammar of an actor that is named: a lower-case letter, then up to 15 lower-case letters or underscores
     */
    public const ACTOR_PATTERN = '/^[a-z][a-z_]{0,15}$/D';

    /**
     * The feature the call was made for
     *
     * @return string
     */
    public function getFeatureKey(): string;

    /**
     * What the model was asked to do
     *
     * @return Ability
     */
    public function getAbility(): Ability;

    /**
     * The provider the call went to; empty when it is not known
     *
     * @return string
     */
    public function getProviderCode(): string;

    /**
     * The model asked; empty when it is not known
     *
     * @return string
     */
    public function getModel(): string;

    /**
     * How the call ended
     *
     * @return Outcome
     */
    public function getOutcome(): Outcome;

    /**
     * Why the call was not answered, as a code; empty when it was answered or no code applies
     *
     * @return string
     */
    public function getReason(): string;

    /**
     * Whether the answer's probabilities are the writing model's own estimate
     *
     * @return bool
     */
    public function isEstimated(): bool;

    /**
     * The requests sent and the tokens spent
     *
     * @return UsageInterface
     */
    public function getUsage(): UsageInterface;

    /**
     * How long the call took, in milliseconds
     *
     * @return int
     */
    public function getDurationMs(): int;

    /**
     * What was asked; null when it is not kept
     *
     * @return string|null
     */
    public function getRequestText(): ?string;

    /**
     * What was answered; null when it is not kept
     *
     * @return string|null
     */
    public function getAnswerText(): ?string;

    /**
     * What the call cost, in billionths of a US dollar at the price it had when it was made; null when not priced
     *
     * An estimate of the provider's invoice, which is what counts.
     *
     * @return int|null
     */
    public function getCostNano(): ?int;

    /**
     * Whether the cost was estimated from what was sent, as for a call that timed out without reporting its usage
     *
     * @return bool
     */
    public function isCostEstimated(): bool;

    /**
     * Where the price of the cost came from; null when the call was not priced
     *
     * @return PriceSource|null
     */
    public function getCostSource(): ?PriceSource;

    /**
     * Who asked: `admin`, `cron` or `cli`; empty when the application cannot name anyone
     *
     * `admin` is an admin user in an admin request, `cron` a cron run, `cli` a console command.
     *
     * @return string
     */
    public function getActor(): string;

    /**
     * The id of the admin user who asked; null when the call was not asked by a signed-in admin user
     *
     * @return int|null
     */
    public function getActorUserId(): ?int;

    /**
     * What the call was about, as the consumer labelled it; empty when it did not say
     *
     * @return string
     */
    public function getSubject(): string;
}
