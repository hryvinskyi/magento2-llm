<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\CoreReasonInterface;
use Hryvinskyi\Llm\Api\Data\ProtocolReasonInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Magento\Framework\Phrase;

/**
 * Words why a request was not answered, from its reason code alone, as the Usage page's request rows show it
 *
 * One map from code to a short phrase, for every code the core decides, every code protocol adapters share and every
 * transport failure. A protocol module may word a code only it ends a call with through the `phrases` argument
 * (source phrases keyed by code); a code neither knows reads "Failed". No phrase holds the status number a provider
 * answered with or any text that came from the provider: the code is all a phrase is chosen by.
 */
class ReasonWording
{
    /**
     * @param array<string,string> $phrases Source phrases of codes the core does not publish, keyed by code
     */
    public function __construct(
        private readonly array $phrases = []
    ) {
    }

    /**
     * The phrase of a reason code, in the reader's language
     *
     * @param string $reason
     * @return string
     */
    public function phraseFor(string $reason): string
    {
        $phrase = $this->corePhrases()[$reason] ?? null;
        if ($phrase !== null) {
            return (string) $phrase;
        }
        $contributed = $this->phrases[$reason] ?? null;

        return $contributed === null ? (string) __('Failed') : (string) __($contributed);
    }

    /**
     * The phrase of each code the core publishes
     *
     * @return array<string, Phrase>
     */
    private function corePhrases(): array
    {
        return [
            CoreReasonInterface::MODULE_OFF => __('AI Models switched off'),
            CoreReasonInterface::FEATURE_OFF => __('Feature switched off'),
            CoreReasonInterface::CREDENTIAL_REFUSED => __('Key refused'),
            CoreReasonInterface::EXCEPTION => __('Could not be completed'),
            CoreReasonInterface::OUTCOME => __('Unexpected answer'),
            CoreReasonInterface::SETTINGS => __('Settings could not be read'),
            CoreReasonInterface::BUDGET => __('Budget could not be checked'),
            CoreReasonInterface::DAILY_LIMIT => __('Daily limit reached'),
            CoreReasonInterface::MONTHLY_BUDGET => __('Budget used up'),
            CoreReasonInterface::TOO_MANY_OPTIONS => __('Too many options'),
            CoreReasonInterface::INPUT => __('Too long to send'),
            CoreReasonInterface::ANSWERS => __('Answers did not match'),
            CoreReasonInterface::OPTION => __('Answer not among the options'),
            CoreReasonInterface::MODEL => __('Answer named an unknown model'),
            CoreReasonInterface::SCHEMA => __('Answer not in the expected form'),
            CoreReasonInterface::EMPTY_TEXT => __('Empty answer'),
            ProtocolReasonInterface::UNAUTHORIZED => __('Key refused'),
            ProtocolReasonInterface::RATE_LIMITED => __('Asked to slow down'),
            ProtocolReasonInterface::REJECTED => __('Request not accepted'),
            ProtocolReasonInterface::SERVER_ERROR => __('Provider error'),
            ProtocolReasonInterface::UNENCODABLE_REQUEST => __('Request could not be written'),
            ProtocolReasonInterface::UNREADABLE_BODY => __('Answer could not be read'),
            ProtocolReasonInterface::REFUSAL => __('Model declined'),
            ProtocolReasonInterface::CUT_OFF => __('Answer cut off'),
            ProtocolReasonInterface::UNFINISHED => __('Answer incomplete'),
            ProtocolReasonInterface::NO_TEXT => __('Empty answer'),
            ProtocolReasonInterface::NOT_JSON => __('Answer not in the expected form'),
            ProtocolReasonInterface::ECHOED_CREDENTIAL => __('Answer repeated the key'),
            TransportFailure::RefusedAddress->value => __('Address not allowed'),
            TransportFailure::Connect->value => __('Could not connect'),
            TransportFailure::Timeout->value => __('No answer'),
            TransportFailure::TooLarge->value => __('Answer too large'),
            TransportFailure::Protocol->value => __('Connection failed'),
        ];
    }
}
