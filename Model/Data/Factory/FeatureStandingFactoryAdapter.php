<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\Data\FeatureState;
use Hryvinskyi\Llm\Api\Protocol\ResolvedSettingsInterface;
use Hryvinskyi\Llm\Model\Settings\FeatureStanding;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingFactory;
use Hryvinskyi\Llm\Model\Settings\FeatureStandingFactoryInterface;

/**
 * Creates feature standings through the factory Magento generates for FeatureStanding.
 *
 * A standing without a stop leaves it out rather than passing null: the compiled object manager reads a null
 * handed to an enum-typed parameter as "not given".
 */
class FeatureStandingFactoryAdapter implements FeatureStandingFactoryInterface
{
    /**
     * @param FeatureStandingFactory $standingFactory
     */
    public function __construct(
        private readonly FeatureStandingFactory $standingFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        ResolvedSettingsInterface $settings,
        string $providerCode,
        ?FeatureState $stop = null
    ): FeatureStanding {
        $arguments = ['settings' => $settings, 'providerCode' => $providerCode];
        if ($stop !== null) {
            $arguments['stop'] = $stop;
        }

        return $this->standingFactory->create($arguments);
    }
}
