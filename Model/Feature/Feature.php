<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Data\TryLinkInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\FeatureSampleInterface;

/**
 * A feature declared entirely in `di.xml`, as a virtual type of this class with the arguments `key`, `label`,
 * `ability` (the ability's value, `decision` or `writing`), `moduleName`, `disclosure` and, for another limit
 * than the default, `defaultDailyLimit` — registering a feature needs no PHP.
 *
 * How the screens show it is declared with optional arguments, each "not declared" by default (the presentation
 * reader then shows its fallback): `moduleLabel` (the product name, a source phrase), `icon` (a Material Symbols
 * name), `description` (what it does, a source phrase), `places` (an array of source phrases naming the screens it
 * is used on), `trigger` (`button` or `background`), `typicalInputTokens` and `typicalOutputTokens` (whole numbers,
 * 0 or more), `resultNote` (what happens to an answer, a source phrase), `tryRoute` and `tryLabel` (both or neither:
 * an admin route `front/controller/action` and the phrase that points to it) and `sample` (an object implementing
 * FeatureSampleInterface).
 *
 * Every other argument is a plain string, integer or array because `di.xml` cannot pass an enum: the class turns
 * the ability's and the trigger's values into the enums itself. Every phrase is kept exactly as declared; nothing
 * is translated here.
 */
class Feature implements FeatureInterface, PresentationDeclarationInterface
{
    /**
     * Grammar of a module name, e.g. `Vendor_Module`
     */
    private const MODULE_NAME_PATTERN = '/^[A-Z][A-Za-z0-9]*_[A-Z][A-Za-z0-9]*$/D';

    /**
     * @var Ability
     */
    private readonly Ability $ability;

    /**
     * @var FeatureTrigger
     */
    private readonly FeatureTrigger $trigger;

    /**
     * @var list<string>
     */
    private readonly array $places;

    /**
     * @param string $key
     * @param string $label
     * @param string $ability
     * @param string $moduleName
     * @param string $disclosure
     * @param int $defaultDailyLimit attempts a day until the merchant sets another; 0 for no limit
     * @param string $moduleLabel the product name; empty for the module name
     * @param string $icon a Material Symbols name; empty for the default icon
     * @param string $description what the feature does; empty for the disclosure
     * @param array<mixed> $places the screens the feature is used on, each a source phrase
     * @param string $trigger the trigger's value, `button` or `background`
     * @param int $typicalInputTokens about how many tokens a request sends; 0 when not known
     * @param int $typicalOutputTokens about how many tokens an answer uses; 0 when not known
     * @param string $resultNote what happens to an answer; empty when not declared
     * @param string $tryRoute an admin route, `front/controller/action`; empty for none
     * @param string $tryLabel the phrase that points to that route; empty for none
     * @param FeatureSampleInterface|null $sample builds an example request input; null for none
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly string $key,
        private readonly string $label,
        string $ability,
        private readonly string $moduleName,
        private readonly string $disclosure,
        private readonly int $defaultDailyLimit = self::DEFAULT_DAILY_LIMIT,
        private readonly string $moduleLabel = '',
        private readonly string $icon = '',
        private readonly string $description = '',
        array $places = [],
        string $trigger = 'button',
        private readonly int $typicalInputTokens = 0,
        private readonly int $typicalOutputTokens = 0,
        private readonly string $resultNote = '',
        private readonly string $tryRoute = '',
        private readonly string $tryLabel = '',
        private readonly ?FeatureSampleInterface $sample = null
    ) {
        if (preg_match(self::KEY_PATTERN, $key) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_FEATURE_KEY,
                sprintf('Feature key "%s" must match %s.', $key, self::KEY_PATTERN)
            );
        }
        $this->ability = Ability::tryFrom($ability) ?? throw new InvalidDeclarationException(
            InvalidDeclarationException::REASON_ABILITY,
            sprintf('Feature "%s" declares the unknown ability "%s".', $key, $ability)
        );
        if (trim($label) === '') {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_LABEL,
                sprintf('Feature "%s" needs a label.', $key)
            );
        }
        if (preg_match(self::MODULE_NAME_PATTERN, $moduleName) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_MODULE_NAME,
                sprintf('Feature "%s" needs the name of the module that registers it, as Vendor_Module.', $key)
            );
        }
        if (trim($disclosure) === '') {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_DISCLOSURE,
                sprintf('Feature "%s" needs a disclosure of what leaves the store when it runs.', $key)
            );
        }
        if ($defaultDailyLimit < 0) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_DAILY_LIMIT,
                sprintf('Feature "%s" declares a negative daily limit.', $key)
            );
        }
        $this->trigger = FeatureTrigger::tryFrom($trigger) ?? throw new InvalidDeclarationException(
            InvalidDeclarationException::REASON_TRIGGER,
            sprintf('Feature "%s" declares the unknown trigger "%s"; use button or background.', $key, $trigger)
        );
        $this->places = $this->validPlaces($key, $places);
        $this->checkPresentation($key, $icon, $typicalInputTokens, $typicalOutputTokens, $tryRoute, $tryLabel);
    }

    /**
     * @inheritDoc
     */
    public function getKey(): string
    {
        return $this->key;
    }

    /**
     * @inheritDoc
     */
    public function getLabel(): string
    {
        return $this->label;
    }

    /**
     * @inheritDoc
     */
    public function getAbility(): Ability
    {
        return $this->ability;
    }

    /**
     * @inheritDoc
     */
    public function getModuleName(): string
    {
        return $this->moduleName;
    }

    /**
     * @inheritDoc
     */
    public function getDisclosure(): string
    {
        return $this->disclosure;
    }

    /**
     * @inheritDoc
     */
    public function getDefaultDailyLimit(): int
    {
        return $this->defaultDailyLimit;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredModuleLabel(): string
    {
        return $this->moduleLabel;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredIcon(): string
    {
        return $this->icon;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredDescription(): string
    {
        return $this->description;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredPlaces(): array
    {
        return $this->places;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredTrigger(): FeatureTrigger
    {
        return $this->trigger;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredTypicalInputTokens(): int
    {
        return $this->typicalInputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredTypicalOutputTokens(): int
    {
        return $this->typicalOutputTokens;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredResultNote(): string
    {
        return $this->resultNote;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredTryRoute(): string
    {
        return $this->tryRoute;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredTryLabel(): string
    {
        return $this->tryLabel;
    }

    /**
     * @inheritDoc
     */
    public function getDeclaredSample(): ?FeatureSampleInterface
    {
        return $this->sample;
    }

    /**
     * The declared places as a list, each a phrase that is not blank
     *
     * @param string $key
     * @param array<mixed> $places
     * @return list<string>
     * @throws InvalidDeclarationException
     */
    private function validPlaces(string $key, array $places): array
    {
        $valid = [];
        foreach ($places as $place) {
            if (!is_string($place) || trim($place) === '') {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_PLACES,
                    sprintf('Feature "%s" declares a place that is not a phrase.', $key)
                );
            }
            $valid[] = $place;
        }

        return $valid;
    }

    /**
     * Refuse a declared icon, token count or try link that breaks its rule
     *
     * @param string $key
     * @param string $icon
     * @param int $typicalInputTokens
     * @param int $typicalOutputTokens
     * @param string $tryRoute
     * @param string $tryLabel
     * @return void
     * @throws InvalidDeclarationException
     */
    private function checkPresentation(
        string $key,
        string $icon,
        int $typicalInputTokens,
        int $typicalOutputTokens,
        string $tryRoute,
        string $tryLabel
    ): void {
        if ($icon !== '' && preg_match(FeaturePresentationInterface::ICON_PATTERN, $icon) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ICON,
                sprintf('Feature "%s" declares an icon that is not a Material Symbols name.', $key)
            );
        }
        if ($typicalInputTokens < 0 || $typicalOutputTokens < 0) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_TOKENS,
                sprintf('Feature "%s" declares a negative typical token count.', $key)
            );
        }
        if (($tryRoute === '') !== (trim($tryLabel) === '')) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ROUTE,
                sprintf('Feature "%s" declares a try route and its label only together.', $key)
            );
        }
        if ($tryRoute !== '' && preg_match(TryLinkInterface::ROUTE_PATTERN, $tryRoute) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_ROUTE,
                sprintf('Feature "%s" declares a try route that is not front/controller/action.', $key)
            );
        }
    }
}
