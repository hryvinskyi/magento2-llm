<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Connection;

use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionRefusal;
use Hryvinskyi\Llm\Api\Data\ConnectionTestReason;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Api\Protocol\HttpExchangeInterface;
use Hryvinskyi\Llm\Api\Protocol\ModelListingInterface;
use Hryvinskyi\Llm\Api\Protocol\TransportFailure;
use Hryvinskyi\Llm\Api\ProviderRegistryInterface;
use Hryvinskyi\Llm\Model\Health\ProviderHealthInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests a provider through the connection rule and the transport every call uses: with its protocol's model
 * listing when the protocol has one, else with its protocol's probe.
 *
 * - The connection rule decides where a stored credential may go; this class only reads its answer. When an
 *   endpoint is typed without a credential and the rule refuses the stored credential there, the answer is
 *   `credential_required` and nothing is sent. A typed credential travels only to the typed endpoint, or to the
 *   stored one when none is typed, and only in a header.
 * - A listing sends no model, so the rule is asked without its model checks: a provider whose model is not chosen
 *   yet can be tested. A stored model that holds the credential the test would carry is still refused, like any
 *   other refusal: `not_configured`, with the refusal `model_holds_credential`, and nothing is sent.
 * - Every request is sent over the connection the rule built, with this test's total timeout.
 * - The first exchange decides the reason, by the same maps whether it was a listing's or a probe's. No status
 *   code, body or header of what the endpoint answered leaves this class; of a listing only the model ids do,
 *   each a model name, at most ConnectionTestResultInterface::MAX_MODELS.
 * - The result names the origin the test went to or would have gone to: the typed endpoint's, else the endpoint's
 *   the provider would be called at. It is what the merchant typed or a module declared, never what an endpoint
 *   answered.
 * - Nothing typed is stored, no daily limit is spent and no journal line is written.
 * - A provider that refused its stored key on a call is tested all the same: the test never asks whether it is
 *   paused. A test that passes with nothing typed proves the stored key and ends the pause (ProviderHealthInterface);
 *   a test with a typed key or endpoint proves nothing about the stored settings and leaves it, and a test that
 *   fails never starts one. A pause that cannot be ended is logged, and the test's answer stands.
 */
class ConnectionTester implements ConnectionTesterInterface
{
    /**
     * The total timeout of each request a test sends, in seconds
     */
    public const TOTAL_SECONDS = 10;

    /**
     * Refusals about the stored credential: with a typed endpoint, they ask for a typed credential
     */
    private const CREDENTIAL_REFUSALS = [
        ConnectionRefusal::NoCredential->value => true,
        ConnectionRefusal::OriginMismatch->value => true,
        ConnectionRefusal::UnboundCredential->value => true,
    ];

    /**
     * Statuses with a reason of their own
     */
    private const STATUS_REASONS = [
        401 => ConnectionTestReason::Unauthorized,
        403 => ConnectionTestReason::Unauthorized,
        404 => ConnectionTestReason::NotFound,
        429 => ConnectionTestReason::RateLimited,
    ];

    /**
     * Status classes (the hundreds digit) with a reason of their own
     */
    private const STATUS_CLASS_REASONS = [
        2 => ConnectionTestReason::Ok,
        5 => ConnectionTestReason::ServerError,
    ];

    /**
     * The transport's failures, by value
     */
    private const FAILURE_REASONS = [
        TransportFailure::RefusedAddress->value => ConnectionTestReason::RefusedAddress,
        TransportFailure::Connect->value => ConnectionTestReason::Connect,
        TransportFailure::Timeout->value => ConnectionTestReason::Timeout,
        TransportFailure::TooLarge->value => ConnectionTestReason::TooLarge,
        TransportFailure::Protocol->value => ConnectionTestReason::Protocol,
    ];

    /**
     * @param ProviderRegistryInterface $providers
     * @param ConnectionResolver $resolver
     * @param ProbePool $probes
     * @param Prober $prober
     * @param ConnectionTestResultFactoryInterface $resultFactory
     * @param ListingPool $listings
     * @param ModelLister $lister
     * @param ProviderHealthInterface $health
     * @param LoggerInterface $logger
     * @param int $totalSeconds the total timeout of each request a test sends
     */
    public function __construct(
        private readonly ProviderRegistryInterface $providers,
        private readonly ConnectionResolver $resolver,
        private readonly ProbePool $probes,
        private readonly Prober $prober,
        private readonly ConnectionTestResultFactoryInterface $resultFactory,
        private readonly ListingPool $listings,
        private readonly ModelLister $lister,
        private readonly ProviderHealthInterface $health,
        private readonly LoggerInterface $logger,
        private readonly int $totalSeconds = self::TOTAL_SECONDS
    ) {
    }

    /**
     * @inheritDoc
     */
    public function test(
        string $providerCode,
        string $endpoint = '',
        #[\SensitiveParameter] string $credential = ''
    ): ConnectionTestResultInterface {
        if (!$this->providers->has($providerCode)) {
            return $this->resultFactory->create(ConnectionTestReason::UnknownProvider);
        }
        $typedEndpoint = trim($endpoint);
        $typedCredential = trim($credential) !== '' ? $credential : '';
        $listing = $this->listings->get($this->providers->get($providerCode)->getProtocol());
        $status = $this->resolver->candidateStatus($providerCode, $typedEndpoint, $typedCredential, $listing === null);
        $origin = $status->getEndpointOrigin();
        $refusal = $status->getRefusal();
        if ($refusal !== null) {
            return $this->refused($refusal, $typedEndpoint !== '' && $typedCredential === '', $origin);
        }
        $result = $listing !== null
            ? $this->listed($listing, $providerCode, $typedEndpoint, $typedCredential, $origin)
            : $this->probed($providerCode, $typedEndpoint, $typedCredential, $origin);
        if ($result->getReason() === ConnectionTestReason::Ok && $typedEndpoint === '' && $typedCredential === '') {
            $this->endPause($providerCode);
        }

        return $result;
    }

    /**
     * End the provider's pause after a test of its stored settings passed; a failure is logged, the answer stands
     *
     * @param string $providerCode
     * @return void
     */
    private function endPause(string $providerCode): void
    {
        try {
            $this->health->clear($providerCode);
        } catch (\Throwable $exception) {
            $this->logger->error(
                'A passed AI connection test could not end the provider\'s pause; the next call stays paused.',
                ['provider' => $providerCode, 'exception' => $exception]
            );
        }
    }

    /**
     * The test by the protocol's model listing: no model is sent
     *
     * @param ModelListingInterface $listing
     * @param string $providerCode
     * @param string $typedEndpoint
     * @param string $typedCredential
     * @param string $origin
     * @return ConnectionTestResultInterface
     */
    private function listed(
        ModelListingInterface $listing,
        string $providerCode,
        string $typedEndpoint,
        #[\SensitiveParameter] string $typedCredential,
        string $origin
    ): ConnectionTestResultInterface {
        $connection = $this->resolver->candidateConnection($providerCode, $typedEndpoint, $typedCredential, false);
        if ($connection === null) {
            return $this->resultFactory->create(ConnectionTestReason::NotConfigured, null, [], false, $origin);
        }
        $run = $this->lister->list($listing, $connection, $this->totalSeconds);

        return $this->resultFactory->create(
            $this->reasonOf($run['exchange']),
            null,
            $run['models'],
            $run['listed'],
            $origin
        );
    }

    /**
     * The test by the protocol's probe, which names the provider's model
     *
     * @param string $providerCode
     * @param string $typedEndpoint
     * @param string $typedCredential
     * @param string $origin
     * @return ConnectionTestResultInterface
     */
    private function probed(
        string $providerCode,
        string $typedEndpoint,
        #[\SensitiveParameter] string $typedCredential,
        string $origin
    ): ConnectionTestResultInterface {
        $probe = $this->probes->get($this->providers->get($providerCode)->getProtocol());
        if ($probe === null) {
            return $this->resultFactory->create(ConnectionTestReason::NoProbe, null, [], false, $origin);
        }
        $connection = $this->resolver->candidateConnection($providerCode, $typedEndpoint, $typedCredential);
        if ($connection === null) {
            return $this->resultFactory->create(ConnectionTestReason::NotConfigured, null, [], false, $origin);
        }
        return $this->resultFactory->create(
            $this->reasonOf($this->prober->send($probe, $connection, $this->totalSeconds)),
            null,
            [],
            false,
            $origin
        );
    }

    /**
     * The answer when the connection rule refuses
     *
     * @param ConnectionRefusal $refusal
     * @param bool $onlyEndpointTyped whether an endpoint was typed and the stored credential would go to it
     * @param string $origin
     * @return ConnectionTestResultInterface
     */
    private function refused(
        ConnectionRefusal $refusal,
        bool $onlyEndpointTyped,
        string $origin
    ): ConnectionTestResultInterface {
        if ($refusal === ConnectionRefusal::UnknownProvider) {
            return $this->resultFactory->create(ConnectionTestReason::UnknownProvider);
        }
        $reason = $onlyEndpointTyped && isset(self::CREDENTIAL_REFUSALS[$refusal->value])
            ? ConnectionTestReason::CredentialRequired
            : ConnectionTestReason::NotConfigured;

        return $this->resultFactory->create($reason, $refusal, [], false, $origin);
    }

    /**
     * What an exchange means, without what was answered
     *
     * @param HttpExchangeInterface $exchange
     * @return ConnectionTestReason
     */
    private function reasonOf(HttpExchangeInterface $exchange): ConnectionTestReason
    {
        $failure = $exchange->getFailure();
        if ($failure !== null) {
            return self::FAILURE_REASONS[$failure->value];
        }
        $status = $exchange->getStatus();

        return self::STATUS_REASONS[$status]
            ?? self::STATUS_CLASS_REASONS[intdiv($status, 100)]
            ?? ConnectionTestReason::Unexpected;
    }
}
