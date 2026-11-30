<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeaturePresentationsInterface;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageRoutes;
use Magento\Backend\Model\UrlInterface;

/**
 * Where the setup wizard points once the connection is saved: the Usage page, and the screen of the first registered
 * feature whose module declares a place to try it.
 *
 * The AI module names no consumer's screen: the try link's route and label are the feature's own declaration. The
 * addresses carry the admin's secret key, so they are built here for the signed-in session.
 *
 * @phpstan-type TryIt array{feature: string, label: string, url: string}
 */
class ConnectionLinks
{
    /**
     * @param UrlInterface $urls
     * @param FeatureRegistryInterface $features
     * @param FeaturePresentationsInterface $presentations
     */
    public function __construct(
        private readonly UrlInterface $urls,
        private readonly FeatureRegistryInterface $features,
        private readonly FeaturePresentationsInterface $presentations
    ) {
    }

    /**
     * The address of the Usage page
     *
     * @return string
     */
    public function usage(): string
    {
        return $this->urls->getUrl(UsageRoutes::PAGE);
    }

    /**
     * The first registered feature's place to try it
     *
     * The feature's name and the link's label in the reader's language, and the address; null when no feature
     * declares one.
     *
     * @return TryIt|null
     * @throws UnknownFeatureException Never for a key the registry lists
     */
    public function tryIt(): ?array
    {
        foreach ($this->features->all() as $key => $feature) {
            $link = $this->presentations->of($key)->getTryLink();
            if ($link === null) {
                continue;
            }

            return [
                'feature' => (string) __($feature->getLabel()),
                'label' => (string) __($link->getLabel()),
                'url' => $this->urls->getUrl($link->getRoute()),
            ];
        }

        return null;
    }
}
