<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\ModelInfoInterface;
use Hryvinskyi\Llm\Api\Data\ModelPriceInterface;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * What a catalogue says about one model, valid by construction; built through ModelInfoFactoryInterface.
 *
 * The price comes last and defaults to null, so the factory adapter leaves it out when there is none.
 */
class ModelInfo implements ModelInfoInterface
{
    /**
     * @var list<string>
     */
    private readonly array $aliases;

    /**
     * @param string $id
     * @param array<mixed> $aliases
     * @param string $description
     * @param int $contextTokens
     * @param bool $recommended
     * @param ModelPriceInterface|null $price
     * @throws InvalidDeclarationException
     */
    public function __construct(
        private readonly string $id,
        array $aliases = [],
        private readonly string $description = '',
        private readonly int $contextTokens = 0,
        private readonly bool $recommended = false,
        private readonly ?ModelPriceInterface $price = null
    ) {
        if (preg_match(ProviderInterface::MODEL_PATTERN, $id) !== 1) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_MODEL,
                sprintf('A model id must match %s.', ProviderInterface::MODEL_PATTERN)
            );
        }
        if ($contextTokens < 0) {
            throw new InvalidDeclarationException(
                InvalidDeclarationException::REASON_DEFINITION,
                sprintf('Model "%s" needs a context size of 0 or more.', $id)
            );
        }
        $this->aliases = $this->validAliases($id, $aliases);
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return $this->aliases;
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
    public function getContextTokens(): int
    {
        return $this->contextTokens;
    }

    /**
     * @inheritDoc
     */
    public function getPrice(): ?ModelPriceInterface
    {
        return $this->price;
    }

    /**
     * @inheritDoc
     */
    public function isRecommended(): bool
    {
        return $this->recommended;
    }

    /**
     * The aliases, each a model name other than the id, none twice
     *
     * @param string $id
     * @param array<mixed> $aliases
     * @return list<string>
     * @throws InvalidDeclarationException
     */
    private function validAliases(string $id, array $aliases): array
    {
        $valid = [];
        foreach ($aliases as $alias) {
            if (!is_string($alias) || preg_match(ProviderInterface::MODEL_PATTERN, $alias) !== 1) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ALIAS,
                    sprintf('Every alias of model "%s" must be a model name.', $id)
                );
            }
            if ($alias === $id || in_array($alias, $valid, true)) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ALIAS,
                    sprintf('Model "%s" names the alias "%s" twice or as its own id.', $id, $alias)
                );
            }
            $valid[] = $alias;
        }

        return $valid;
    }
}
