<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Data\FeatureStateInterface;
use Hryvinskyi\Llm\Api\Data\FeatureStateInterfaceFactory;
use Hryvinskyi\Llm\Model\Feature\FeatureStateFactoryInterface;

/**
 * Creates feature states through the factory Magento generates for FeatureStateInterface.
 *
 * A moment that is not there is left out rather than passed as null: the compiled object manager reads a null
 * handed to a class-typed parameter as "not given".
 */
class FeatureStateFactoryAdapter implements FeatureStateFactoryInterface
{
    /**
     * @param FeatureStateInterfaceFactory $stateFactory
     */
    public function __construct(
        private readonly FeatureStateInterfaceFactory $stateFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        FeatureState $state,
        ?\DateTimeImmutable $since = null,
        ?\DateTimeImmutable $until = null
    ): FeatureStateInterface {
        $arguments = ['state' => $state];
        if ($since !== null) {
            $arguments['since'] = $since;
        }
        if ($until !== null) {
            $arguments['until'] = $until;
        }

        return $this->stateFactory->create($arguments);
    }
}
