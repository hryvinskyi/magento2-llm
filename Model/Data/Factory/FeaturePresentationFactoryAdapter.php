<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterface;
use Hryvinskyi\Llm\Api\Data\FeaturePresentationInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\FeatureTrigger;
use Hryvinskyi\Llm\Api\Data\TryLinkInterface;
use Hryvinskyi\Llm\Api\Data\TryLinkInterfaceFactory;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentationFactoryInterface;

/**
 * Creates feature presentations and try links through the factories Magento generates for their interfaces.
 *
 * A null try link is left out rather than passed: the compiled object manager reads a null it is handed as "not
 * given".
 */
class FeaturePresentationFactoryAdapter implements FeaturePresentationFactoryInterface
{
    /**
     * @param FeaturePresentationInterfaceFactory $presentationFactory
     * @param TryLinkInterfaceFactory $tryLinkFactory
     */
    public function __construct(
        private readonly FeaturePresentationInterfaceFactory $presentationFactory,
        private readonly TryLinkInterfaceFactory $tryLinkFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $moduleLabel,
        string $icon,
        string $description,
        array $places,
        FeatureTrigger $trigger,
        int $typicalInputTokens,
        int $typicalOutputTokens,
        string $resultNote,
        string $sampleInput,
        ?TryLinkInterface $tryLink = null
    ): FeaturePresentationInterface {
        $arguments = [
            'moduleLabel' => $moduleLabel,
            'icon' => $icon,
            'description' => $description,
            'places' => $places,
            'trigger' => $trigger,
            'typicalInputTokens' => $typicalInputTokens,
            'typicalOutputTokens' => $typicalOutputTokens,
            'resultNote' => $resultNote,
            'sampleInput' => $sampleInput,
        ];

        return $this->presentationFactory->create(
            $tryLink === null ? $arguments : $arguments + ['tryLink' => $tryLink]
        );
    }

    /**
     * @inheritDoc
     */
    public function tryLink(string $route, string $label): TryLinkInterface
    {
        return $this->tryLinkFactory->create(['route' => $route, 'label' => $label]);
    }
}
