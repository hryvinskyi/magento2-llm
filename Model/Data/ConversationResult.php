<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationJson;
use Hryvinskyi\Llm\Model\Data\Conversation\ConversationTurnData;
use stdClass;

/**
 * How one turn ended, with a complete answer when the outcome allows it.
 *
 * @phpstan-import-type ConversationToolCall from ConversationRequestInterface
 * @phpstan-import-type ConversationContinuation from ConversationRequestInterface
 */
class ConversationResult implements ConversationResultInterface
{
    /** @var list<ConversationToolCall> */
    private readonly array $toolCalls;

    /** @var ConversationContinuation|null */
    private readonly ?array $continuation;

    /** @var ''|'tool_use'|'end_turn'|'max_tokens' */
    private readonly string $stopReason;

    /**
     * @param ConversationJson $json
     * @param ConversationTurnData $turnData
     * @param Outcome $outcome
     * @param UsageInterface $usage
     * @param string $text
     * @param string $stopReason
     * @param string $provider
     * @param string $model
     * @param string $reason
     * @param stdClass|null $answer
     */
    public function __construct(
        ConversationJson $json,
        private readonly ConversationTurnData $turnData,
        private readonly Outcome $outcome,
        private readonly UsageInterface $usage,
        private readonly string $text = '',
        string $stopReason = '',
        private readonly string $provider = '',
        private readonly string $model = '',
        private readonly string $reason = '',
        ?stdClass $answer = null
    ) {
        $this->assertMetadata();
        $calls = $answer->toolCalls ?? [];
        $json->assertBounded(
            $calls,
            ConversationRequestInterface::MAX_HISTORY_BYTES,
            ConversationRequestInterface::MAX_JSON_DEPTH,
            InvalidRequestException::REASON_OUTCOME
        );
        $toolCalls = $turnData->calls($calls);
        $continuation = $turnData->continuation($answer->continuation ?? null);
        if ($continuation !== null && $continuation['provider'] !== $provider) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                'A continuation must belong to the provider that answered.'
            );
        }
        $this->stopReason = $this->checkedStop($stopReason, $toolCalls !== [], $continuation !== null);
        $this->toolCalls = $toolCalls;
        $this->continuation = $continuation;
    }

    /**
     * Check the exchange's attribution and reason code.
     *
     * @return void
     */
    private function assertMetadata(): void
    {
        if (($this->provider === '' && $this->outcome->isAnswered())
            || ($this->provider !== '' && preg_match(ProviderInterface::CODE_PATTERN, $this->provider) !== 1)
        ) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                'An answered conversation requires a valid provider code.'
            );
        }
        if ($this->model !== '' && preg_match(ProviderInterface::MODEL_PATTERN, $this->model) !== 1) {
            throw new InvalidRequestException(InvalidRequestException::REASON_MODEL, 'The model name is invalid.');
        }
        if ($this->reason !== '' && ($this->outcome->isAnswered()
            || preg_match(Outcome::REASON_PATTERN, $this->reason) !== 1)
        ) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                'Only an unanswered turn can carry a reason code.'
            );
        }
    }

    /**
     * Require assistant content consistent with the final stop.
     *
     * @param string $stop
     * @param bool $hasCalls
     * @param bool $hasContinuation
     * @return ''|'tool_use'|'end_turn'|'max_tokens'
     */
    private function checkedStop(string $stop, bool $hasCalls, bool $hasContinuation): string
    {
        if (!$this->outcome->isAnswered()) {
            if ($stop !== '' || $this->text !== '' || $hasCalls || $hasContinuation) {
                throw new InvalidRequestException(
                    InvalidRequestException::REASON_OUTCOME,
                    'An unanswered conversation cannot carry an assistant turn.'
                );
            }

            return '';
        }
        $complete = match ($stop) {
            self::STOP_TOOL_USE => $hasCalls,
            self::STOP_END_TURN, self::STOP_MAX_TOKENS => !$hasCalls && trim($this->text) !== '',
            default => false,
        };
        if (!$complete || !mb_check_encoding($this->text, 'UTF-8')) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OUTCOME,
                'A conversation answer needs UTF-8 text or complete calls and a consistent stop reason.'
            );
        }

        return $stop;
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
    public function getText(): string
    {
        return $this->text;
    }

    /**
     * @inheritDoc
     */
    public function getToolCalls(): array
    {
        return $this->turnData->copyCalls($this->toolCalls);
    }

    /**
     * @inheritDoc
     */
    public function getStopReason(): string
    {
        return $this->stopReason;
    }

    /**
     * @inheritDoc
     */
    public function getContinuation(): ?array
    {
        return $this->continuation === null ? null : $this->turnData->copyContinuation($this->continuation);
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
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * @inheritDoc
     */
    public function getModel(): string
    {
        return $this->model;
    }
}
