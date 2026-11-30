<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Connection;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Model\Connection\CredentialBinding;
use Hryvinskyi\Llm\Model\Endpoint\EndpointRules;
use Hryvinskyi\Llm\Test\Unit\AssertsRefusal;
use Hryvinskyi\Llm\Test\Unit\Fake\ProviderFactory;
use PHPUnit\Framework\TestCase;

/**
 * Which origin a key entered now is bound to
 */
class CredentialBindingTest extends TestCase
{
    use AssertsRefusal;

    /**
     * @var CredentialBinding
     */
    private CredentialBinding $binding;

    protected function setUp(): void
    {
        $this->binding = new CredentialBinding(new EndpointRules());
    }

    public function testAKeySavedWithAnEndpointIsBoundToThatEndpointsOrigin(): void
    {
        self::assertSame(
            'https://other.test.example:8443',
            $this->binding->originFor(
                $this->provider('https://llm.test.example'),
                'https://Other.test.example:8443/v1/'
            )
        );
    }

    public function testAKeySavedWithAnEmptyEndpointIsBoundToTheDeclaredDefault(): void
    {
        self::assertSame(
            'https://llm.test.example',
            $this->binding->originFor($this->provider('https://llm.test.example/v1'), '')
        );
    }

    public function testAKeySavedAloneIsBoundToTheDeclaredDefault(): void
    {
        self::assertSame(
            'https://llm.test.example',
            $this->binding->originFor($this->provider('https://llm.test.example/v1'), null)
        );
    }

    public function testThereIsNothingToBindToWithoutAnEndpointOrADefault(): void
    {
        self::assertNull($this->binding->originFor($this->provider(''), ''));
        self::assertNull($this->binding->originFor($this->provider(''), null));
    }

    public function testASubmittedValueThatIsNotAnEndpointIsRefused(): void
    {
        self::assertRequestRefused(
            InvalidRequestException::REASON_ENDPOINT,
            fn () => $this->binding->originFor($this->provider('https://llm.test.example'), 'http://other.test.example')
        );
    }

    private function provider(string $defaultEndpoint): ProviderInterface
    {
        return (new ProviderFactory())->create(
            'test_provider',
            'Test provider',
            'test_protocol',
            [Ability::Writing],
            $defaultEndpoint,
            '',
            true,
            $defaultEndpoint === ''
        );
    }
}
