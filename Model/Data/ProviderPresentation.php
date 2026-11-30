<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * How a provider is shown, valid by construction; built through ProviderPresentationFactoryInterface.
 *
 * The key hint is printed into a form field as a placeholder, so it is held to short printable ASCII: a real key
 * would not fit the rule's spirit, but a long pasted value would not fit its letter either.
 */
class ProviderPresentation implements ProviderPresentationInterface
{
    /**
     * Grammar of a key hint: printable ASCII, at most KEY_HINT_MAX_LENGTH characters
     */
    private const KEY_HINT_PATTERN = '/^[\x20-\x7E]{0,' . self::KEY_HINT_MAX_LENGTH . '}$/D';

    /**
     * @param string $description
     * @param string $icon
     * @param string $keyHint
     * @param string $consoleHint
     * @param int $sortOrder
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly string $description = '',
        private readonly string $icon = self::DEFAULT_ICON,
        private readonly string $keyHint = '',
        private readonly string $consoleHint = '',
        private readonly int $sortOrder = 0
    ) {
        if (preg_match(self::ICON_PATTERN, $icon) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ICON,
                sprintf('An icon must be a Material Symbols name matching %s.', self::ICON_PATTERN)
            );
        }
        if (preg_match(self::KEY_HINT_PATTERN, $keyHint) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_KEY_HINT,
                sprintf(
                    'A key hint must be at most %d printable ASCII characters.',
                    self::KEY_HINT_MAX_LENGTH
                )
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * @inheritDoc
     */
    public function getIcon(): string
    {
        return $this->icon;
    }

    /**
     * @inheritDoc
     */
    public function getKeyHint(): string
    {
        return $this->keyHint;
    }

    /**
     * @inheritDoc
     */
    public function getConsoleHint(): string
    {
        return $this->consoleHint;
    }

    /**
     * @inheritDoc
     */
    public function getSortOrder(): int
    {
        return $this->sortOrder;
    }
}
