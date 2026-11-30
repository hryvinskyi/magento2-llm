<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Magento\Framework\Phrase;

/**
 * What the settings screens print about a connection test, from its reason codes alone.
 *
 * Three phrases per result: the word (a short status), the note (one sentence of what to do) and the line (the
 * origin and a short outcome). They name the origin and the number of models, and nothing else of the result:
 * never a status code, a header or a body, and no model id. A refusal is worded by RefusalWording, which names
 * no stored value either.
 */
class TestWording
{
    /**
     * @param ProviderRegistryInterface $providers
     * @param RefusalWording $refusalWording
     * @param int $totalSeconds the total timeout of a test's request, as the tester applies it
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly RefusalWording $refusalWording,
        private readonly int $totalSeconds = ConnectionTester::TOTAL_SECONDS
    ) {
    }

    /**
     * The short status of a result
     *
     * @param ConnectionTestResultInterface $result
     * @return Phrase
     */
    public function wordFor(ConnectionTestResultInterface $result): Phrase
    {
        $words = [
            ConnectionTestReason::Ok->value => __('Connected'),
            ConnectionTestReason::Unauthorized->value => __('Key rejected'),
            ConnectionTestReason::NotFound->value => __('Address not found'),
            ConnectionTestReason::RateLimited->value => __('Too many requests'),
            ConnectionTestReason::ServerError->value => __('Provider error'),
            ConnectionTestReason::Unexpected->value => __('Unexpected answer'),
            ConnectionTestReason::RefusedAddress->value => __('Address refused'),
            ConnectionTestReason::Connect->value => __('No answer'),
            ConnectionTestReason::Timeout->value => __('No answer'),
            ConnectionTestReason::TooLarge->value => __('Answer too large'),
            ConnectionTestReason::Protocol->value => __('Connection failed'),
            ConnectionTestReason::NotConfigured->value => __('Not set up'),
            ConnectionTestReason::CredentialRequired->value => __('Key needed'),
            ConnectionTestReason::NoProbe->value => __('Cannot be tested'),
            ConnectionTestReason::UnknownProvider->value => __('Not installed'),
        ];

        return $words[$result->getReason()->value];
    }

    /**
     * One sentence of what to do about a result
     *
     * @param ConnectionTestResultInterface $result
     * @param string $providerCode the provider that was tested
     * @return Phrase
     */
    public function noteFor(ConnectionTestResultInterface $result, string $providerCode): Phrase
    {
        $refusal = $result->getRefusal();
        if ($refusal !== null) {
            return $this->refusalWording->sentenceFor($refusal);
        }
        $origin = $result->getOrigin();
        $notes = [
            ConnectionTestReason::Ok->value => $this->connectedNote($result),
            ConnectionTestReason::Unauthorized->value => __(
                'The provider refused this key. Check that it is complete and has not been revoked.'
            ),
            ConnectionTestReason::NotFound->value => $this->notFoundNote($providerCode),
            ConnectionTestReason::RateLimited->value => __(
                'The provider is limiting requests for this key. Wait a minute, then test again.'
            ),
            ConnectionTestReason::ServerError->value => __(
                'The provider could not answer just now. Test again in a few minutes.'
            ),
            ConnectionTestReason::Unexpected->value => __(
                'The address answered, but not the way this provider answers. Check the address.'
            ),
            ConnectionTestReason::RefusedAddress->value => __(
                'This store sends no request to that address: it is not a public address it may reach. '
                . 'Check the address.'
            ),
            ConnectionTestReason::Connect->value => __(
                'The server could not connect to %1. Check the address and the server\'s outgoing firewall.',
                $origin
            ),
            ConnectionTestReason::Timeout->value => __(
                'The server could not reach %1. Check its outgoing firewall.',
                $origin
            ),
            ConnectionTestReason::TooLarge->value => __(
                'The address answered with more than a provider sends. Check the address.'
            ),
            ConnectionTestReason::Protocol->value => __(
                'The answer from %1 could not be read. Check the address.',
                $origin
            ),
            ConnectionTestReason::NotConfigured->value => __('This provider is not set up yet.'),
            ConnectionTestReason::CredentialRequired->value => __('Enter the API key to test this address.'),
            ConnectionTestReason::NoProbe->value => __('This provider offers no test request.'),
            ConnectionTestReason::UnknownProvider->value => $this->refusalWording->sentenceFor(
                ConnectionRefusal::UnknownProvider
            ),
        ];

        return $notes[$result->getReason()->value];
    }

    /**
     * The status panel's line: the origin and a short outcome, or the outcome alone when there is no origin
     *
     * @param ConnectionTestResultInterface $result
     * @return Phrase
     */
    public function lineFor(ConnectionTestResultInterface $result): Phrase
    {
        $outcomes = [
            ConnectionTestReason::Ok->value => $this->connectedOutcome($result),
            ConnectionTestReason::Unauthorized->value => __('key refused'),
            ConnectionTestReason::NotFound->value => __('address not found'),
            ConnectionTestReason::RateLimited->value => __('too many requests'),
            ConnectionTestReason::ServerError->value => __('provider error'),
            ConnectionTestReason::Unexpected->value => __('unexpected answer'),
            ConnectionTestReason::RefusedAddress->value => __('address refused, nothing sent'),
            ConnectionTestReason::Connect->value => __('could not connect'),
            ConnectionTestReason::Timeout->value => __('no answer after %1 s', $this->totalSeconds),
            ConnectionTestReason::TooLarge->value => __('answer too large'),
            ConnectionTestReason::Protocol->value => __('unreadable answer'),
            ConnectionTestReason::NotConfigured->value => __('not sent'),
            ConnectionTestReason::CredentialRequired->value => __('not sent'),
            ConnectionTestReason::NoProbe->value => __('not sent'),
            ConnectionTestReason::UnknownProvider->value => __('not sent'),
        ];
        $outcome = $outcomes[$result->getReason()->value];
        $origin = $result->getOrigin();

        return $origin !== '' ? __('%1 · %2', $origin, $outcome->render()) : $outcome;
    }

    /**
     * The note of a test the provider answered: how many models the key can use, when it listed them
     *
     * @param ConnectionTestResultInterface $result
     * @return Phrase
     */
    private function connectedNote(ConnectionTestResultInterface $result): Phrase
    {
        if (!$result->isListed()) {
            return __('The provider answered.');
        }
        $count = count($result->getModels());
        if ($count === 0) {
            return __('The provider answered but lists no model for this key. Enter the model ID in the next step.');
        }

        return $count === 1
            ? __('1 model available to this key.')
            : __('%1 models available to this key.', $count);
    }

    /**
     * The outcome of a test the provider answered: how many models it listed, when it listed them
     *
     * @param ConnectionTestResultInterface $result
     * @return Phrase
     */
    private function connectedOutcome(ConnectionTestResultInterface $result): Phrase
    {
        if (!$result->isListed()) {
            return __('answered');
        }
        $count = count($result->getModels());

        return $count === 1 ? __('1 model') : __('%1 models', $count);
    }

    /**
     * The note of an address that answered "not found": an endpoint the merchant typed may answer but not list
     *
     * @param string $providerCode
     * @return Phrase
     */
    private function notFoundNote(string $providerCode): Phrase
    {
        $requiresEndpoint = $this->providers->has($providerCode)
            && $this->providers->get($providerCode)->requiresEndpoint();

        return $requiresEndpoint
            ? __('This address answers but does not list its models. Enter the model ID in the next step.')
            : __('The provider did not recognise the address.');
    }
}
