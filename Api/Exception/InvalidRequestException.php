<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api\Exception;

/**
 * A value a caller built is invalid, or a feature was asked for an ability it was not registered with.
 *
 * Always a programming error of the caller, never an expected refusal: those are outcomes. The reason is
 * machine-readable (one of the REASON_* constants); the message is plain English for a log and is never
 * translated or shown to a shopper. Neither carries a credential.
 *
 * @api
 */
class InvalidRequestException extends \InvalidArgumentException
{
    public const REASON_ABILITY = 'ability';
    public const REASON_QUESTION_ID = 'question_id';
    public const REASON_INSTRUCTIONS = 'instructions';
    public const REASON_CRITERIA = 'criteria';
    public const REASON_STATE = 'state';
    public const REASON_QUESTIONS = 'questions';
    public const REASON_THRESHOLDS = 'thresholds';
    public const REASON_PROBABILITY = 'probability';
    public const REASON_OPTION = 'option';
    public const REASON_ANSWERS = 'answers';
    public const REASON_USAGE = 'usage';
    public const REASON_OUTCOME = 'outcome';
    public const REASON_PROVIDER = 'provider';
    public const REASON_MODEL = 'model';
    public const REASON_INPUT = 'input';
    public const REASON_SCHEMA = 'schema';
    public const REASON_MAX_OUTPUT_TOKENS = 'max_output_tokens';
    public const REASON_ENDPOINT = 'endpoint';
    public const REASON_CREDENTIAL = 'credential';
    public const REASON_DAILY_LIMIT = 'daily_limit';
    public const REASON_PATH = 'path';
    public const REASON_QUERY = 'query';
    public const REASON_HEADER = 'header';
    public const REASON_BODY = 'body';
    public const REASON_TIMEOUT = 'timeout';
    public const REASON_EXCHANGE = 'exchange';
    public const REASON_FEATURE_KEY = 'feature_key';
    public const REASON_CALL_REASON = 'call_reason';
    public const REASON_DURATION = 'duration';
    public const REASON_COST = 'cost';
    public const REASON_AMOUNT = 'amount';
    public const REASON_MONTH = 'month';
    public const REASON_ACTOR = 'actor';
    public const REASON_SUBJECT = 'subject';
    public const REASON_PAGE_SIZE = 'page_size';
    public const REASON_FEATURE_STATE = 'feature_state';

    /**
     * @param string $reason one of the REASON_* constants
     * @param string $message what was wrong, in plain English, without the credential
     * @param \Throwable|null $previous
     */
    public function __construct(
        private readonly string $reason,
        string $message,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * The machine-readable reason: one of the REASON_* constants
     *
     * @return string
     */
    public function getReason(): string
    {
        return $this->reason;
    }
}
