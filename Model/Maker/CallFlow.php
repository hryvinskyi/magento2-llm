<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\CallContextFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ThresholdsInterface;
use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Api\Protocol\ConnectionInterface;
use Hryvinskyi\Llm\Model\Area\CallAreaInterface;
use Hryvinskyi\Llm\Model\Budget\BudgetInterface;
use Hryvinskyi\Llm\Model\Call\CallActorInterface;
use Hryvinskyi\Llm\Model\Clock\ClockInterface;
use Hryvinskyi\Llm\Model\Feature\FeatureStateOutcomes;
use Hryvinskyi\Llm\Model\Journal\CallListeners;
use Hryvinskyi\Llm\Model\Money\CallSpending;
use Hryvinskyi\Llm\Model\Money\CostInterface;
use Hryvinskyi\Llm\Model\Money\SpendTicketInterface;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingsInterface;

/**
 * The one flow every call to a model runs through, whatever its ability:
 * 1. a call from a storefront or web API request throws, before anything else is looked at;
 * 2. an unknown feature key throws, and so does a feature registered for the other ability: these and the first
 *    are the only exceptions a caller ever sees;
 * 3. the feature's standing (FeatureStandingsInterface) decides whether it is served: a feature that is switched
 *    off answers `off` with the reason `module_off` or `feature_off`; one without a connection answers
 *    `not_configured`, with the reason `credential_refused` when its provider refused the stored key on an
 *    earlier call and no reason otherwise (FeatureStateOutcomes words each stop as the feature's state does);
 * 4. so does a provider whose protocol has no adapter that serves the ability;
 * 5. the call is priced (CallSpending) and, when the policy is pause, a budget is set and the call is priced, its
 *    likely cost is reserved of the month's money budget; a reservation that does not fit answers `over_budget`
 *    with the reason `monthly_budget` and tells the admin, once a month, that the features are paused. Only then
 *    is an attempt of the feature's daily limit reserved; none left answers `over_budget` with the reason
 *    `daily_limit` and gives the money reservation back. The money comes first so a refused attempt costs no
 *    money, and a call refused for money spends no attempt. The results of steps 3–5 send nothing, notify no
 *    listener and write no journal line;
 * 6. the protocol call: whatever it throws becomes `failed` with the reason `exception`, logged as critical
 *    without any credential;
 * 7. an adapter's result is checked, not trusted, and rebuilt by the core. An answered one must fit this request,
 *    else it becomes `malformed` with the code of what was wrong, keeping the usage the adapter reported. An
 *    unanswered one keeps its outcome, its usage and the reason the adapter named — a reason outside the
 *    grammar of reason codes is dropped, so no text from the wire reaches the result. An adapter that answers
 *    with one of the outcomes of steps 3–5 gets `failed` with the reason `outcome`: only the core may say nothing
 *    was sent;
 * 8. every request beyond the reserved one is added to today's count, and the call's cost (at the price it was
 *    opened with) replaces its money reservation on the month's spend; a cost above the reservation can take the
 *    month past its budget by that difference and no more;
 * 9. the call listeners are told once, with the call's record, its cost, its duration from the clock's
 *    monotonic reading, who asked as the core reads it (never as the caller says) and what the call was about,
 *    the caller's subject cleaned again by the core's own context, whoever implemented the one handed in;
 * 10. the result is returned.
 * The reason the result carries is the reason the journal line carries: the record is built from the result.
 * When the feature's settings or its protocol adapter cannot be read the call ends as `failed` with the reason
 * `settings`, when the call cannot be priced or the month's money or the daily count cannot be reached with
 * `budget`: before anything is sent, logged and told to nobody (a money reservation already made is given back).
 * A failure while counting, charging, giving back or telling is logged and the result stands. A caller must not
 * hold a database transaction open across a call: the money reservation and the daily count each run in their own
 * short statement or transaction, and a lock taken inside the caller's would be held until it commits. Nothing is
 * kept between calls.
 */
class CallFlow
{
    /**
     * The outcomes only the core may give: nothing was sent
     */
    private const NOT_SENT = [
        Outcome::Off->value => true,
        Outcome::NotConfigured->value => true,
        Outcome::OverBudget->value => true,
    ];

    /**
     * @param CallAreaInterface $area
     * @param FeatureRegistryInterface $features
     * @param FeatureStandingsInterface $standings
     * @param BudgetInterface $budget
     * @param CallListeners $listeners
     * @param ClockInterface $clock
     * @param FailureLog $failures
     * @param ReasonGrammar $reasons
     * @param CallSpending $spending
     * @param CallActorInterface $actor
     * @param CallContextFactoryInterface $contexts
     * @param FeatureStateOutcomes $stateOutcomes
     */
    public function __construct(
        private readonly CallAreaInterface $area,
        private readonly FeatureRegistryInterface $features,
        private readonly FeatureStandingsInterface $standings,
        private readonly BudgetInterface $budget,
        private readonly CallListeners $listeners,
        private readonly ClockInterface $clock,
        private readonly FailureLog $failures,
        private readonly ReasonGrammar $reasons,
        private readonly CallSpending $spending,
        private readonly CallActorInterface $actor,
        private readonly CallContextFactoryInterface $contexts,
        private readonly FeatureStateOutcomes $stateOutcomes
    ) {
    }

    /**
     * Run one call for a feature
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param TRequest $request
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param CallContextInterface|null $context what the call is about; null when the caller does not say
     * @return TResult
     * @throws ForbiddenAreaException
     * @throws UnknownFeatureException
     * @throws InvalidRequestException with reason `ability`
     */
    public function run(
        string $featureKey,
        object $request,
        AbilityCallInterface $call,
        ?CallContextInterface $context = null
    ): object {
        $this->area->assertAllowed();
        $this->assertServes($featureKey, $call->ability());
        try {
            $standing = $this->standings->standing($featureKey);
            $settings = $standing->getSettings();
            $thresholds = $settings->getThresholds();
            $stop = $standing->getStop();
            $stopOutcome = $stop === null ? null : $this->stateOutcomes->outcomeOf($stop);
            if ($stop !== null && $stopOutcome !== null) {
                $reason = $this->stateOutcomes->reasonOf($stop);

                return $call->unanswered($stopOutcome, $thresholds, '', '', null, $reason);
            }
            $connection = $settings->getConnection();
            $prepare = $connection === null ? null : $call->sender($connection, $request, $thresholds);
            if ($connection === null || $prepare === null) {
                return $call->unanswered(Outcome::NotConfigured, $thresholds);
            }
            $dailyLimit = $settings->getDailyLimit();
        } catch (\Throwable $exception) {
            return $this->unprepared($featureKey, $call, null, CoreReasonInterface::SETTINGS, $exception);
        }
        try {
            $cap = $call->outputCap($request);
        } catch (\Throwable $exception) {
            return $this->unprepared($featureKey, $call, $thresholds, CoreReasonInterface::BUDGET, $exception);
        }
        try {
            $sender = $prepare($cap);
        } catch (\Throwable $exception) {
            return $this->unprepared($featureKey, $call, $thresholds, CoreReasonInterface::SETTINGS, $exception);
        }
        try {
            $ticket = $this->spending->open($connection, $call->sentTexts($request), $cap);
        } catch (\Throwable $exception) {
            return $this->unprepared($featureKey, $call, $thresholds, CoreReasonInterface::BUDGET, $exception);
        }
        if ($ticket->isRefused()) {
            $this->noticeRefusal($featureKey, $ticket);

            return $call->unanswered(
                Outcome::OverBudget,
                $thresholds,
                '',
                '',
                null,
                CoreReasonInterface::MONTHLY_BUDGET
            );
        }
        try {
            if (!$this->budget->reserve($featureKey, $dailyLimit)) {
                $this->release($featureKey, $ticket);

                return $call->unanswered(
                    Outcome::OverBudget,
                    $thresholds,
                    '',
                    '',
                    null,
                    CoreReasonInterface::DAILY_LIMIT
                );
            }
        } catch (\Throwable $exception) {
            $this->release($featureKey, $ticket);

            return $this->unprepared($featureKey, $call, $thresholds, CoreReasonInterface::BUDGET, $exception);
        }

        return $this->send($featureKey, $request, $call, $connection, $thresholds, $sender, $ticket, $context);
    }

    /**
     * Tell the admin that the money budget paused the features; a notice that cannot be sent is logged
     *
     * @param string $featureKey
     * @param SpendTicketInterface $ticket
     * @return void
     */
    private function noticeRefusal(string $featureKey, SpendTicketInterface $ticket): void
    {
        try {
            $this->spending->noticeRefusal($ticket);
        } catch (\Throwable $exception) {
            $this->failures->log(
                'The notice that the AI budget is used up could not be sent; the call was refused all the same.',
                $featureKey,
                $exception
            );
        }
    }

    /**
     * Give back a money reservation of a call that is not sent; a failure is logged, the reservation then expires
     *
     * @param string $featureKey
     * @param SpendTicketInterface $ticket
     * @return void
     */
    private function release(string $featureKey, SpendTicketInterface $ticket): void
    {
        try {
            $this->spending->release($ticket);
        } catch (\Throwable $exception) {
            $this->failures->log(
                'The money an AI call reserved could not be given back; it stops counting when it expires.',
                $featureKey,
                $exception
            );
        }
    }

    /**
     * Refuse a feature that is not registered, or registered for the other ability
     *
     * @param string $featureKey
     * @param Ability $ability
     * @return void
     * @throws UnknownFeatureException
     * @throws InvalidRequestException
     */
    private function assertServes(string $featureKey, Ability $ability): void
    {
        $registered = $this->features->get($featureKey)->getAbility();
        if ($registered !== $ability) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_ABILITY,
                sprintf(
                    'The feature "%s" is registered for %s; it cannot be asked for %s.',
                    $featureKey,
                    $registered->value,
                    $ability->value
                )
            );
        }
    }

    /**
     * The end of a call that could not be prepared: nothing was sent, nobody is told
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param ThresholdsInterface|null $thresholds
     * @param string $reason
     * @param \Throwable $exception
     * @return TResult
     */
    private function unprepared(
        string $featureKey,
        AbilityCallInterface $call,
        ?ThresholdsInterface $thresholds,
        string $reason,
        \Throwable $exception
    ): object {
        $this->failures->log(
            sprintf('An AI call could not be prepared (%s); nothing was sent and the call ended as failed.', $reason),
            $featureKey,
            $exception
        );

        return $call->unanswered(Outcome::Failed, $thresholds, '', '', null, $reason);
    }

    /**
     * Make the reserved call, count it, charge it and tell the listeners
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param TRequest $request
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param ConnectionInterface $connection
     * @param ThresholdsInterface $thresholds
     * @param \Closure():TResult $sender
     * @param SpendTicketInterface $ticket
     * @param CallContextInterface|null $context
     * @return TResult
     */
    private function send(
        string $featureKey,
        object $request,
        AbilityCallInterface $call,
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds,
        \Closure $sender,
        SpendTicketInterface $ticket,
        ?CallContextInterface $context
    ): object {
        $started = $this->clock->monotonicMs();
        $result = $this->attempt($featureKey, $request, $call, $connection, $thresholds, $sender);
        $durationMs = max(0, $this->clock->monotonicMs() - $started);
        $this->settle($featureKey, $call, $result, $connection);
        $cost = $this->charge($featureKey, $call, $result, $connection, $ticket);
        $this->tell($featureKey, $request, $call, $result, $durationMs, $connection, $cost, $context);

        return $result;
    }

    /**
     * The call's cost, put on the month in place of its reservation; a cost that cannot be added is logged
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param TResult $result
     * @param ConnectionInterface $connection
     * @param SpendTicketInterface $ticket
     * @return CostInterface
     */
    private function charge(
        string $featureKey,
        AbilityCallInterface $call,
        object $result,
        ConnectionInterface $connection,
        SpendTicketInterface $ticket
    ): CostInterface {
        $cost = $this->spending->costOf($ticket, $call->outcome($result), $call->usage($result));
        try {
            $this->spending->settle($ticket, $cost);
        } catch (\Throwable $exception) {
            $this->failures->log(
                'The cost of an AI call could not be added to the month; the call itself was not affected.',
                $featureKey,
                $exception,
                $connection
            );
        }

        return $cost;
    }

    /**
     * The protocol call and the check of what it answered; nothing it throws gets out
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param TRequest $request
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param ConnectionInterface $connection
     * @param ThresholdsInterface $thresholds
     * @param \Closure():TResult $sender
     * @return TResult the result the core built
     */
    private function attempt(
        string $featureKey,
        object $request,
        AbilityCallInterface $call,
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds,
        \Closure $sender
    ): object {
        $provider = $connection->getProvider()->getCode();
        $model = $connection->getModel();
        try {
            return $this->checked($request, $call, $sender(), $connection, $thresholds);
        } catch (CallNotSentException $exception) {
            return $call->unanswered(Outcome::Failed, $thresholds, $provider, $model, null, $exception->getReason());
        } catch (\Throwable $exception) {
            $this->failures->log(
                'An AI protocol adapter threw; the call ended as failed.',
                $featureKey,
                $exception,
                $connection
            );

            $reason = CoreReasonInterface::EXCEPTION;

            return $call->unanswered(Outcome::Failed, $thresholds, $provider, $model, null, $reason);
        }
    }

    /**
     * What an adapter answered, rebuilt by the core
     *
     * @template TRequest of object
     * @template TResult of object
     * @param TRequest $request
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param TResult $result
     * @param ConnectionInterface $connection
     * @param ThresholdsInterface $thresholds
     * @return TResult
     */
    private function checked(
        object $request,
        AbilityCallInterface $call,
        object $result,
        ConnectionInterface $connection,
        ThresholdsInterface $thresholds
    ): object {
        $provider = $connection->getProvider()->getCode();
        $model = $connection->getModel();
        $outcome = $call->outcome($result);
        $usage = $call->usage($result);
        if (isset(self::NOT_SENT[$outcome->value])) {
            $reason = CoreReasonInterface::OUTCOME;

            return $call->unanswered(Outcome::Failed, $thresholds, $provider, $model, $usage, $reason);
        }
        if (!$outcome->isAnswered()) {
            $reason = $this->reasons->codeOrEmpty($call->reason($result));

            return $call->unanswered($outcome, $thresholds, $provider, $model, $usage, $reason);
        }
        try {
            return $call->answered($request, $result, $connection, $thresholds);
        } catch (MalformedAnswerException $exception) {
            $reason = $this->reasons->codeOrEmpty($exception->getReason());

            return $call->unanswered(Outcome::Malformed, $thresholds, $provider, $model, $usage, $reason);
        }
    }

    /**
     * Count every request beyond the reserved one; a count that cannot be written is logged, the result stands
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param TResult $result
     * @param ConnectionInterface $connection
     * @return void
     */
    private function settle(
        string $featureKey,
        AbilityCallInterface $call,
        object $result,
        ConnectionInterface $connection
    ): void {
        try {
            $beyondReserved = $call->usage($result)->getRequests() - 1;
            if ($beyondReserved > 0) {
                $this->budget->add($featureKey, $beyondReserved);
            }
        } catch (\Throwable $exception) {
            $this->failures->log(
                'The attempts of an AI call could not be counted; the call itself was not affected.',
                $featureKey,
                $exception,
                $connection
            );
        }
    }

    /**
     * Who asked, as the core reads it; nobody named when it cannot be read, which is logged and records the call
     *
     * @param string $featureKey
     * @param ConnectionInterface $connection
     * @return array{0: string, 1: int|null} the actor and the admin user's id
     */
    private function asker(string $featureKey, ConnectionInterface $connection): array
    {
        try {
            return [$this->actor->code(), $this->actor->userId()];
        } catch (\Throwable $exception) {
            $this->failures->log(
                'Who asked an AI call could not be read; the call is recorded without it.',
                $featureKey,
                $exception,
                $connection
            );

            return ['', null];
        }
    }

    /**
     * Tell every call listener once, with who asked and what about
     *
     * A record that cannot be built is logged; the result stands.
     *
     * @template TRequest of object
     * @template TResult of object
     * @param string $featureKey
     * @param TRequest $request
     * @param AbilityCallInterface<TRequest,TResult> $call
     * @param TResult $result
     * @param int $durationMs
     * @param ConnectionInterface $connection
     * @param CostInterface $cost
     * @param CallContextInterface|null $context
     * @return void
     */
    private function tell(
        string $featureKey,
        object $request,
        AbilityCallInterface $call,
        object $result,
        int $durationMs,
        ConnectionInterface $connection,
        CostInterface $cost,
        ?CallContextInterface $context
    ): void {
        [$actor, $actorUserId] = $this->asker($featureKey, $connection);
        try {
            $record = $call->record(
                $featureKey,
                $request,
                $result,
                $durationMs,
                $cost,
                $context === null ? '' : $this->contexts->create($context->getSubject())->getSubject(),
                $actor,
                $actorUserId
            );
        } catch (\Throwable $exception) {
            $this->failures->log(
                'The record of an AI call could not be built; no listener was told.',
                $featureKey,
                $exception,
                $connection
            );

            return;
        }
        $this->listeners->notify($record);
    }
}
