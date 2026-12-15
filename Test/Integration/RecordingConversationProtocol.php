<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\ConversationRequestInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConversationResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\ConversationProtocolInterface;

/**
 * Records what reaches the protocol without contacting a provider.
 */
class RecordingConversationProtocol implements ConversationProtocolInterface
{
    public const SECRET = 'response-context-secret';

    /**
     * @var list<int>
     */
    public array $outputCaps = [];

    /**
     * @var bool
     */
    public bool $refuseCredential = false;

    /**
     * @param ConversationResultFactoryInterface $results
     * @param UsageFactoryInterface $usages
     */
    public function __construct(
        private readonly ConversationResultFactoryInterface $results,
        private readonly UsageFactoryInterface $usages
    ) {
    }

    /**
     * @inheritDoc
     */
    public function converse(
        ConnectionInterface $connection,
        ConversationRequestInterface $request
    ): ConversationResultInterface {
        $this->outputCaps[] = $request->getMaxOutputTokens();
        $provider = $connection->getProvider()->getCode();
        $model = $connection->getModel();
        if ($this->refuseCredential) {
            return $this->results->unanswered(
                Outcome::Failed,
                $provider,
                $model,
                $this->usages->create(3, 0),
                ProtocolReasonInterface::UNAUTHORIZED
            );
        }

        return $this->results->answered(
            'Draft ready. ' . $connection->getCredential(),
            [],
            ConversationResultInterface::STOP_END_TURN,
            $this->usages->create(10, 5),
            $provider,
            $model,
            ['provider' => $provider, 'data' => ['signature' => self::SECRET]]
        );
    }
}
