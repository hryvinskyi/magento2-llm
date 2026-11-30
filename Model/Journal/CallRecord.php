<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Journal;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * One call that got as far as a provider, valid by construction; built through CallRecordFactoryInterface.
 *
 * The texts and the cost default to null, so the factory adapter leaves out what is not known; who asked and what
 * the call was about come last and default to nobody and nothing.
 */
class CallRecord implements CallRecordInterface
{
    /**
     * Outcomes of a call that never tried: they are a feature's status, never a record
     */
    private const NOT_TRIED = [
        Outcome::Off->value => true,
        Outcome::NotConfigured->value => true,
        Outcome::OverBudget->value => true,
    ];

    /**
     * @var string|null
     */
    private readonly ?string $requestText;

    /**
     * @var string|null
     */
    private readonly ?string $answerText;

    /**
     * @var string
     */
    private readonly string $subject;

    /**
     * @param string $featureKey
     * @param Ability $ability
     * @param Outcome $outcome
     * @param UsageInterface $usage
     * @param int $durationMs
     * @param string $providerCode
     * @param string $model
     * @param string $reason
     * @param bool $estimated
     * @param string|null $requestText
     * @param string|null $answerText
     * @param int|null $costNano
     * @param bool $costEstimated
     * @param PriceSource|null $costSource
     * @param string $actor
     * @param int|null $actorUserId
     * @param string $subject
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly string $featureKey,
        private readonly Ability $ability,
        private readonly Outcome $outcome,
        private readonly UsageInterface $usage,
        private readonly int $durationMs,
        private readonly string $providerCode = '',
        private readonly string $model = '',
        private readonly string $reason = '',
        private readonly bool $estimated = false,
        ?string $requestText = null,
        ?string $answerText = null,
        private readonly ?int $costNano = null,
        private readonly bool $costEstimated = false,
        private readonly ?PriceSource $costSource = null,
        private readonly string $actor = '',
        private readonly ?int $actorUserId = null,
        string $subject = ''
    ) {
        $this->assertFeature();
        $this->assertOutcome();
        $this->assertProvider();
        $this->assertReason();
        $this->assertCounts();
        $this->assertCost();
        $this->assertActor();
        $this->subject = $this->checkedSubject($subject);
        $this->requestText = $this->capped($requestText);
        $this->answerText = $this->capped($answerText);
    }

    /**
     * @inheritDoc
     */
    public function getFeatureKey(): string
    {
        return $this->featureKey;
    }

    /**
     * @inheritDoc
     */
    public function getAbility(): Ability
    {
        return $this->ability;
    }

    /**
     * @inheritDoc
     */
    public function getProviderCode(): string
    {
        return $this->providerCode;
    }

    /**
     * @inheritDoc
     */
    public function getModel(): string
    {
        return $this->model;
    }

    /**
     * @inheritDoc
     */
    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    /**
     * @inheritDoc
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @inheritDoc
     */
    public function isEstimated(): bool
    {
        return $this->estimated;
    }

    /**
     * @inheritDoc
     */
    public function getUsage(): UsageInterface
    {
        return $this->usage;
    }

    /**
     * @inheritDoc
     */
    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    /**
     * @inheritDoc
     */
    public function getRequestText(): ?string
    {
        return $this->requestText;
    }

    /**
     * @inheritDoc
     */
    public function getAnswerText(): ?string
    {
        return $this->answerText;
    }

    /**
     * @inheritDoc
     */
    public function getCostNano(): ?int
    {
        return $this->costNano;
    }

    /**
     * @inheritDoc
     */
    public function isCostEstimated(): bool
    {
        return $this->costEstimated;
    }

    /**
     * @inheritDoc
     */
    public function getCostSource(): ?PriceSource
    {
        return $this->costSource;
    }

    /**
     * @inheritDoc
     */
    public function getActor(): string
    {
        return $this->actor;
    }

    /**
     * @inheritDoc
     */
    public function getActorUserId(): ?int
    {
        return $this->actorUserId;
    }

    /**
     * @inheritDoc
     */
    public function getSubject(): string
    {
        return $this->subject;
    }

    /**
     * Refuse a feature key outside the grammar
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertFeature(): void
    {
        if (preg_match(FeatureInterface::KEY_PATTERN, $this->featureKey) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_FEATURE_KEY,
                sprintf('A call record names its feature by a key matching %s.', FeatureInterface::KEY_PATTERN)
            );
        }
    }

    /**
     * Refuse the outcome of a call that never tried
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertOutcome(): void
    {
        if (isset(self::NOT_TRIED[$this->outcome->value])) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OUTCOME,
                sprintf('A call that ended %s never tried and is not recorded.', $this->outcome->value)
            );
        }
    }

    /**
     * Refuse a provider code or a model outside the grammar, and an answered call without a provider
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertProvider(): void
    {
        if ($this->providerCode !== '' && preg_match(ProviderInterface::CODE_PATTERN, $this->providerCode) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                sprintf('A provider code must be empty or match %s.', ProviderInterface::CODE_PATTERN)
            );
        }
        if ($this->providerCode === '' && $this->outcome->isAnswered()) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                'An answered call names the provider that answered.'
            );
        }
        if ($this->model !== '' && preg_match(ProviderInterface::MODEL_PATTERN, $this->model) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MODEL,
                sprintf('A model name must be empty or match %s.', ProviderInterface::MODEL_PATTERN)
            );
        }
    }

    /**
     * Refuse a reason outside the grammar, and a reason on an answered call
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertReason(): void
    {
        if ($this->reason === '') {
            return;
        }
        if (preg_match(self::REASON_PATTERN, $this->reason) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                sprintf('A reason must be empty or a code matching %s.', self::REASON_PATTERN)
            );
        }
        if ($this->outcome->isAnswered()) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                'An answered call has no reason.'
            );
        }
    }

    /**
     * Refuse counts the journal cannot hold; the usage refuses negative ones itself
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertCounts(): void
    {
        if ($this->usage->getRequests() > self::MAX_REQUESTS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_USAGE,
                sprintf('A call record holds at most %d requests.', self::MAX_REQUESTS)
            );
        }
        if ($this->usage->getInputTokens() > self::MAX_COUNT || $this->usage->getOutputTokens() > self::MAX_COUNT) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_USAGE,
                sprintf('A call record holds token counts up to %d.', self::MAX_COUNT)
            );
        }
        if ($this->durationMs < 0 || $this->durationMs > self::MAX_COUNT) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_DURATION,
                sprintf('A call record holds a duration from 0 to %d milliseconds.', self::MAX_COUNT)
            );
        }
    }

    /**
     * Refuse a negative cost, a cost without its source or a source without its cost, and an estimate of nothing
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertCost(): void
    {
        if (($this->costNano === null) !== ($this->costSource === null)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_COST,
                'A call record carries a cost exactly when it carries where its price came from.'
            );
        }
        if ($this->costNano !== null && $this->costNano < 0) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_COST,
                'A call record holds a cost of 0 or more.'
            );
        }
        if ($this->costEstimated && $this->costNano === null) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_COST,
                'Only a call record that carries a cost can mark it as estimated.'
            );
        }
    }

    /**
     * Refuse an actor outside the grammar, and a user id that is not one or belongs to nobody
     *
     * @return void
     * @throws InvalidRequestException
     */
    private function assertActor(): void
    {
        if ($this->actor !== '' && preg_match(self::ACTOR_PATTERN, $this->actor) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_ACTOR,
                sprintf('An actor must be empty or match %s.', self::ACTOR_PATTERN)
            );
        }
        if ($this->actorUserId === null) {
            return;
        }
        if ($this->actorUserId < 1 || $this->actorUserId > self::MAX_COUNT) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_ACTOR,
                sprintf('A user id is from 1 to %d.', self::MAX_COUNT)
            );
        }
        if ($this->actor === '') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_ACTOR,
                'A user id belongs to an actor that is named.'
            );
        }
    }

    /**
     * The subject cut to MAX_SUBJECT_CHARS characters, the cut marked; one that is not one clean line is refused
     *
     * @param string $subject
     * @return string
     * @throws InvalidRequestException
     */
    private function checkedSubject(string $subject): string
    {
        $oneLine = mb_check_encoding($subject, 'UTF-8')
            && preg_match('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]/u', $subject) === 0;
        if (!$oneLine) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_SUBJECT,
                'A subject is one line of text in UTF-8, without control characters.'
            );
        }
        if (mb_strlen($subject, 'UTF-8') <= self::MAX_SUBJECT_CHARS) {
            return $subject;
        }

        $kept = self::MAX_SUBJECT_CHARS - mb_strlen(self::TEXT_CUT_MARK, 'UTF-8');

        return mb_substr($subject, 0, $kept, 'UTF-8') . self::TEXT_CUT_MARK;
    }

    /**
     * A text cut to MAX_TEXT_BYTES at a character boundary, the cut marked; null stays null
     *
     * @param string|null $text
     * @return string|null
     */
    private function capped(?string $text): ?string
    {
        if ($text === null || strlen($text) <= self::MAX_TEXT_BYTES) {
            return $text;
        }

        return mb_strcut($text, 0, self::MAX_TEXT_BYTES - strlen(self::TEXT_CUT_MARK), 'UTF-8')
            . self::TEXT_CUT_MARK;
    }
}
