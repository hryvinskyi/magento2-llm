<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Feature;

use Hryvinskyi\Llm\Api\Data\FeatureInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\UnknownFeatureException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;

/**
 * The features other modules add to the `features` argument in their global `etc/di.xml`.
 *
 * Each item is registered under its own key and its item name must be that key. A feature that is not one, two
 * items with the same key, and an item named after another key all fail when the registry is built.
 */
class FeatureRegistry implements FeatureRegistryInterface
{
    /**
     * @var array<string, FeatureInterface>
     */
    private readonly array $features;

    /**
     * @param array<mixed> $features item name (the feature's key) => feature
     * @throws InvalidDeclarationException
     */
    public function __construct(array $features = [])
    {
        $registered = [];
        foreach ($features as $name => $feature) {
            if (!$feature instanceof FeatureInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_DEFINITION,
                    sprintf('Feature item "%s" does not implement FeatureInterface.', $name)
                );
            }
            $key = $feature->getKey();
            if (isset($registered[$key])) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_DUPLICATE,
                    sprintf('Two features are registered under the key "%s".', $key)
                );
            }
            if ((string) $name !== $key) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_MISMATCH,
                    sprintf(
                        'Feature "%s" is registered under the item name "%s"; name the item after its key.',
                        $key,
                        $name
                    )
                );
            }
            $registered[$key] = $feature;
        }
        $this->features = $registered;
    }

    /**
     * @inheritDoc
     */
    public function get(string $key): FeatureInterface
    {
        return $this->features[$key] ?? throw new UnknownFeatureException($key);
    }

    /**
     * @inheritDoc
     */
    public function has(string $key): bool
    {
        return isset($this->features[$key]);
    }

    /**
     * @inheritDoc
     */
    public function all(): array
    {
        return $this->features;
    }
}
