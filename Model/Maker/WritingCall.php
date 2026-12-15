<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ProtocolPoolInterface;
use Hryvinskyi\Llm\Api\SchemaRulesInterface;
use Hryvinskyi\Llm\Model\Money\CostInterface;
use Hryvinskyi\Llm\Model\Settings\CallLimitsInterface;

/**
 * The writing's part of a call.
 *
 * A provider is served by its protocol's writing adapter, else not at all. An answered result is rebuilt for the
 * request that was sent: a text that is not empty and, when the request has a schema, data that matches it;
 * otherwise the answer is malformed. Without a schema the result carries no data, whatever the adapter set.
 *
 * The adapter is handed a request whose output cap is at most the store's longest-answer setting: a request that
 * asks for more is rebuilt with the setting as its cap, never changed in place; one that asks for less keeps its
 * own. The journal keeps the request as the consumer made it.
 *
 * What a writing sends is its instructions, its input and its schema's JSON; it may be billed for its output cap
 * after the ceiling.
 *
 * @implements AbilityCallInterface<WritingRequestInterface, WritingResultInterface>
 */
class WritingCall implements AbilityCallInterface
{
    /**
     * @param ProtocolPoolInterface $protocols
     * @param WritingResultFactoryInterface $results
     * @param SchemaRulesInterface $schemaRules
     * @param CallRecordFactoryInterface $records
     * @param CallTexts $texts
     * @param CallLimitsInterface $callLimits
     * @param WritingRequestFactoryInterface $writingRequests
     */
    public function __construct(
        private readonly ProtocolPoolInterface $protocols,
        private readonly WritingResultFactoryInterface $results,
        private readonly SchemaRulesInterface $schemaRules,
        private readonly CallRecordFactoryInterface $records,
        private readonly CallTexts $texts,
        private readonly CallLimitsInterface $callLimits,
        private readonly WritingRequestFactoryInterface $writingRequests
    ) {
    }

    /**
     * @inheritDoc
     */
    public function ability(): Ability
    {
        return Ability::Writing;
    }

    /**
     * @inheritDoc
     *
     * @throws InvalidRequestException when the capped request cannot be built
     */
    public function sender(ConnectionInterface $connection, object $request, ThresholdsInterface $thresholds): ?\Closure
    {
        $protocol = $this->protocols->writing($connection->getProvider()->getProtocol());
        if ($protocol === null) {
            return null;
        }
        return function (int $cap) use ($protocol, $connection, $request): \Closure {
            $sent = $this->capped($request, $cap);

            return static fn (): WritingResultInterface => $protocol->write($connection, $sent);
        };
    }

    /**
     * @inheritDoc
     */
    public function sentTexts(object $request): array
    {
        $schema = $request->getSchema();
        $schemaJson = $schema === null ? '' : json_encode(
            $schema,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
        );

        return [$request->getInstructions(), $request->getInput(), is_string($schemaJson) ? $schemaJson : ''];
    }

    /**
     * @inheritDoc
     */
    public function outputCap(object $request): int
    {
        return min($request->getMaxOutputTokens(), $this->callLimits->outputCeiling());
    }

    /**
     * @inheritDoc
     */
    public function outcome(object $result): Outcome
    {
        return $result->getOutcome();
    }

    /**
     * @inheritDoc
     */
    public function reason(object $result): string
    {
        return $result->getReason();
    }

    /**
     * @inheritDoc
     */
    public function usage(object $result): UsageInterface
    {
        return $result->getUsage();
    }

    /**
     * @inheritDoc
     *
     * A writing has no thresholds: they are not used.
     */
    public function unanswered(
        Outcome $outcome,
        ?ThresholdsInterface $thresholds,
        string $provider = '',
        string $model = '',
        ?UsageInterface $usage = null,
        string $reason = ''
    ): object {
        return $this->results->unanswered($outcome, $provider, $model, $usage, $reason);
    }

    /**
     * @inheritDoc
     */
    public function answered(
        object $request,
        object $result,
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds
    ): object {
        $text = $result->getText();
        if ($text === '') {
            throw new MalformedAnswerException(
                CoreReasonInterface::EMPTY_TEXT,
                'A writing adapter answered with an empty text.'
            );
        }
        $schema = $request->getSchema();
        $data = $schema === null ? null : $result->getData();
        if ($schema !== null && !$this->schemaRules->matches($schema, $data)) {
            throw new MalformedAnswerException(
                CoreReasonInterface::SCHEMA,
                'A writing adapter answered with data that does not match the schema of the request.'
            );
        }
        $model = $result->getModel();
        try {
            return $this->results->answered(
                $text,
                $data,
                $result->getUsage(),
                $connection->getProvider()->getCode(),
                $model !== '' ? $model : $connection->getModel()
            );
        } catch (InvalidRequestException $exception) {
            throw new MalformedAnswerException(
                $exception->getReason(),
                'A writing adapter answered with a result that cannot be rebuilt: ' . $exception->getMessage(),
                $exception
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function record(
        string $featureKey,
        object $request,
        object $result,
        int $durationMs,
        CostInterface $cost,
        string $subject = '',
        string $actor = '',
        ?int $actorUserId = null
    ): CallRecordInterface {
        return $this->records->create(
            $featureKey,
            Ability::Writing,
            $result->getOutcome(),
            $result->getUsage(),
            $durationMs,
            $result->getProvider(),
            $result->getModel(),
            $result->getReason(),
            false,
            $this->texts->writingRequest($request),
            $result->getOutcome()->isAnswered() ? $this->texts->writingAnswer($result) : null,
            $cost->getNano(),
            $cost->isEstimated(),
            $cost->getSource(),
            $actor,
            $actorUserId,
            $subject
        );
    }

    /**
     * The request the adapter is handed: the consumer's, or a copy capped at the store's longest answer
     *
     * @param WritingRequestInterface $request
     * @param int $cap
     * @return WritingRequestInterface
     * @throws InvalidRequestException
     */
    private function capped(WritingRequestInterface $request, int $cap): WritingRequestInterface
    {
        if ($request->getMaxOutputTokens() === $cap) {
            return $request;
        }

        return $this->writingRequests->create(
            $request->getInstructions(),
            $request->getInput(),
            $request->getSchema(),
            $cap
        );
    }
}
