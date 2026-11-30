<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Magento\Framework\Phrase;

/**
 * Explains a request that was not answered, in a sentence for the request drawer, from its outcome and reason code
 *
 * The sentence of the reason when one is known, else the sentence of the outcome, else a general one. It says only what
 * this module knows of a request: what the provider did and whether anything may have been billed — never what a
 * screen of the module that asked showed, never a status number and never a text that came from the provider.
 */
class FailureExplanation
{
    /**
     * The explanation of a request; null for one that was answered
     *
     * @param Outcome $outcome
     * @param string $reason
     * @return string|null In the reader's language
     */
    public function explain(Outcome $outcome, string $reason): ?string
    {
        if ($outcome->isAnswered()) {
            return null;
        }
        $sentence = $this->byReason()[$reason] ?? $this->byOutcome()[$outcome->value] ?? null;

        return (string) ($sentence ?? __('The request could not be completed.'));
    }

    /**
     * The sentence of each reason the drawer explains
     *
     * @return array<string, Phrase>
     */
    private function byReason(): array
    {
        return [
            ProtocolReasonInterface::UNAUTHORIZED => __('The provider refused the API key. Nothing was billed.'),
            CoreReasonInterface::CREDENTIAL_REFUSED => __(
                'The provider had refused the API key, so nothing was sent.'
            ),
            ProtocolReasonInterface::RATE_LIMITED => __(
                'The provider asked to slow down, and the one retry was refused too. Nothing was billed.'
            ),
            ProtocolReasonInterface::REJECTED => __('The provider would not take the request. Nothing was billed.'),
            ProtocolReasonInterface::SERVER_ERROR => __(
                'The provider answered with an error of its own. Nothing was billed.'
            ),
            ProtocolReasonInterface::REFUSAL => __('The model declined to answer.'),
            ProtocolReasonInterface::CUT_OFF => __(
                'The answer reached the most tokens an answer may use, set in Setup, and was cut off.'
            ),
            ProtocolReasonInterface::ECHOED_CREDENTIAL => __('The answer held the API key, so it was not used.'),
            TransportFailure::Timeout->value => __(
                'No answer came back within the time limit set in Setup. The provider may still bill the tokens '
                . 'sent, so the cost is estimated from what was sent.'
            ),
            TransportFailure::Connect->value => __(
                'The provider could not be reached: the connection or its security handshake failed. Nothing was '
                . 'sent.'
            ),
            TransportFailure::RefusedAddress->value => __(
                'The provider\'s address is not one this store may call. Nothing was sent.'
            ),
            TransportFailure::TooLarge->value => __(
                'The answer was larger than this store accepts, so none of it was kept.'
            ),
            TransportFailure::Protocol->value => __('The connection failed before a whole answer came back.'),
        ];
    }

    /**
     * The sentence of each outcome whose reason the drawer does not explain
     *
     * @return array<string, Phrase>
     */
    private function byOutcome(): array
    {
        return [
            Outcome::TimedOut->value => __('No answer came back within the time limit set in Setup.'),
            Outcome::Malformed->value => __('The answer could not be read, or did not have the expected form.'),
            Outcome::Refused->value => __('The model declined to answer.'),
            Outcome::Off->value => __('The feature was switched off, so nothing was sent.'),
            Outcome::NotConfigured->value => __('Nothing could serve the feature, so nothing was sent.'),
            Outcome::OverBudget->value => __('A limit was reached, so nothing was sent.'),
        ];
    }
}
