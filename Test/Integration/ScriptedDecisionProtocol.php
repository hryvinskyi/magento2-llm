<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Integration;

use Hryvinskyi\Llm\Api\Data\AnswerFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionRequestInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\DecisionResultInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Data\UsageFactoryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;

/**
 * A decision adapter for the tests: it sends nothing and answers every yes/no question with 0.9, as one request of
 * 10 input and 5 output tokens, in the connection's model — or, when the test names a reason, ends the call as
 * failed with that reason, as an adapter does when the provider refuses the key. It counts the calls it was handed
 * and keeps the credential of the last one, so a test can see what reached it.
 */
class ScriptedDecisionProtocol implements DecisionProtocolInterface
{
    /**
     * @var int
     */
    public int $calls = 0;

    /**
     * @var string
     */
    public string $lastCredential = '';

    /**
     * @var string the reason to fail with; empty answers
     */
    public string $failWith = '';

    /**
     * @param AnswerFactoryInterface $answers
     * @param DecisionResultFactoryInterface $results
     * @param UsageFactoryInterface $usages
     */
    public function __construct(
        private readonly AnswerFactoryInterface $answers,
        private readonly DecisionResultFactoryInterface $results,
        private readonly UsageFactoryInterface $usages
    ) {
    }

    /**
     * @inheritDoc
     */
    public function decide(
        ConnectionInterface $connection,
        DecisionRequestInterface $request,
        ThresholdsInterface $thresholds
    ): DecisionResultInterface {
        $this->calls++;
        $this->lastCredential = $connection->getCredential();
        if ($this->failWith !== '') {
            return $this->results->unanswered(
                Outcome::Failed,
                $thresholds,
                $connection->getProvider()->getCode(),
                $connection->getModel(),
                $this->usages->create(0, 0, 1),
                $this->failWith
            );
        }
        $answers = [];
        foreach ($request->getQuestions() as $question) {
            $answers[$question->getId()] = $this->answers->yesNo($question->getId(), 0.9);
        }

        return $this->results->answered(
            $request,
            $answers,
            $thresholds,
            $this->usages->create(10, 5, 1),
            $connection->getProvider()->getCode(),
            $connection->getModel(),
            false
        );
    }
}
