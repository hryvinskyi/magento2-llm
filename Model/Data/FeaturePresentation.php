<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Data\TryLinkInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * How the screens show a feature, valid by construction; built through FeaturePresentationFactoryInterface with
 * every fallback already in place
 */
class FeaturePresentation implements FeaturePresentationInterface
{
    /**
     * @var list<string>
     */
    private readonly array $places;

    /**
     * @param string $moduleLabel
     * @param string $icon
     * @param string $description
     * @param array<mixed> $places
     * @param FeatureTrigger $trigger
     * @param int $typicalInputTokens
     * @param int $typicalOutputTokens
     * @param string $resultNote
     * @param string $sampleInput
     * @param TryLinkInterface|null $tryLink
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly string $moduleLabel,
        private readonly string $icon,
        private readonly string $description,
        array $places,
        private readonly FeatureTrigger $trigger,
        private readonly int $typicalInputTokens,
        private readonly int $typicalOutputTokens,
        private readonly string $resultNote,
        private readonly string $sampleInput,
        private readonly ?TryLinkInterface $tryLink = null
    ) {
        if (trim($moduleLabel) === '' || trim($description) === '') {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_LABEL,
                'A feature presentation needs a module label and a description.'
            );
        }
        if (preg_match(self::ICON_PATTERN, $icon) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ICON,
                'A feature presentation\'s icon is a Material Symbols name.'
            );
        }
        if ($typicalInputTokens < 0 || $typicalOutputTokens < 0) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_TOKENS,
                'A feature presentation\'s typical token counts are 0 or more.'
            );
        }
        $this->places = array_values(array_filter($places, 'is_string'));
    }

    /**
     * @inheritDoc
     */
    public function getModuleLabel(): string
    {
        return $this->moduleLabel;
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
    public function getDescription(): string
    {
        return $this->description;
    }

    /**
     * @inheritDoc
     */
    public function getPlaces(): array
    {
        return $this->places;
    }

    /**
     * @inheritDoc
     */
    public function getTrigger(): FeatureTrigger
    {
        return $this->trigger;
    }

    /**
     * @inheritDoc
     */
    public function getTypicalInputTokens(): int
    {
        return $this->typicalInputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getTypicalOutputTokens(): int
    {
        return $this->typicalOutputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getResultNote(): string
    {
        return $this->resultNote;
    }

    /**
     * @inheritDoc
     */
    public function getTryLink(): ?TryLinkInterface
    {
        return $this->tryLink;
    }

    /**
     * @inheritDoc
     */
    public function getSampleInput(): string
    {
        return $this->sampleInput;
    }
}
