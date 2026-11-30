<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationFactoryInterface;
use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Reads the `presentation` a provider's item declares: an array with `description`, `icon`, `key_hint` and
 * `console_hint` (strings) and `sort_order` (an integer, or a string of one as `di.xml` numbers arrive), each
 * optional.
 *
 * Not an array, a key it does not know or a value of the wrong type is refused with the reason `definition`; an
 * icon or a key hint that breaks its rule with its own reason. Every message names the provider.
 */
class PresentationDeclaration
{
    private const KNOWN_KEYS = ['description', 'icon', 'key_hint', 'console_hint', 'sort_order'];

    /**
     * Grammar of an integer as a string
     */
    private const INTEGER_PATTERN = '/^-?(0|[1-9][0-9]{0,9})$/D';

    /**
     * @param ProviderPresentationFactoryInterface $presentationFactory
     */
    public function __construct(
        private readonly ProviderPresentationFactoryInterface $presentationFactory
    ) {
    }

    /**
     * The presentation a provider declares; the fallback when it declares none
     *
     * @param string $providerCode
     * @param mixed $declared
     * @return ProviderPresentationInterface
     * @throws InvalidDeclarationException
     */
    public function read(string $providerCode, mixed $declared): ProviderPresentationInterface
    {
        if ($declared === null) {
            return $this->presentationFactory->create();
        }
        if (!is_array($declared)) {
            $this->refuse($providerCode, 'declares "presentation" as something other than an array');
        }
        $unknown = array_diff(array_map('strval', array_keys($declared)), self::KNOWN_KEYS);
        if ($unknown !== []) {
            $this->refuse(
                $providerCode,
                sprintf('declares unknown presentation settings: %s', implode(', ', $unknown))
            );
        }
        $description = $this->string($providerCode, $declared, 'description', '');
        $icon = $this->string($providerCode, $declared, 'icon', ProviderPresentationInterface::DEFAULT_ICON);
        $keyHint = $this->string($providerCode, $declared, 'key_hint', '');
        $consoleHint = $this->string($providerCode, $declared, 'console_hint', '');
        $sortOrder = $this->integer($providerCode, $declared, 'sort_order');
        try {
            return $this->presentationFactory->create($description, $icon, $keyHint, $consoleHint, $sortOrder);
        } catch (InvalidDeclarationException $exception) {
            throw new InvalidDeclarationException(
                $exception->getReason(),
                sprintf(
                    'Provider "%s" declares a presentation that breaks a rule. %s',
                    $providerCode,
                    $exception->getMessage()
                ),
                $exception
            );
        }
    }

    /**
     * A string setting
     *
     * @param string $providerCode
     * @param array<mixed> $declared
     * @param string $key
     * @param string $default
     * @return string
     * @throws InvalidDeclarationException
     */
    private function string(string $providerCode, array $declared, string $key, string $default): string
    {
        $value = $declared[$key] ?? $default;
        if (!is_string($value)) {
            $this->refuse($providerCode, sprintf('needs presentation "%s" as a string', $key));
        }

        return $value;
    }

    /**
     * An integer setting, 0 by default
     *
     * @param string $providerCode
     * @param array<mixed> $declared
     * @param string $key
     * @return int
     * @throws InvalidDeclarationException
     */
    private function integer(string $providerCode, array $declared, string $key): int
    {
        $value = $declared[$key] ?? 0;
        if (is_int($value)) {
            return $value;
        }
        if (!is_string($value) || preg_match(self::INTEGER_PATTERN, $value) !== 1) {
            $this->refuse($providerCode, sprintf('needs presentation "%s" as an integer', $key));
        }

        return (int) $value;
    }

    /**
     * Refuse a presentation that cannot be read
     *
     * @param string $providerCode
     * @param string $problem
     * @return never
     * @throws InvalidDeclarationException
     */
    private function refuse(string $providerCode, string $problem): never
    {
        throw new InvalidDeclarationException(
            InvalidDeclarationException::REASON_DEFINITION,
            sprintf('Provider "%s" %s.', $providerCode, $problem)
        );
    }
}
