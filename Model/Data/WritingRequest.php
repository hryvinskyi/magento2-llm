<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;
use Hryvinskyi\Llm\Api\SchemaRulesInterface;

/**
 * Instructions and an input, valid by construction; built through WritingRequestFactoryInterface.
 *
 * The schema rules are a collaborator the container supplies; the request refuses a schema they do not support,
 * so a request with a schema can always be sent to every provider.
 */
class WritingRequest implements WritingRequestInterface
{
    /**
     * @param SchemaRulesInterface $schemaRules
     * @param string $instructions
     * @param string $input
     * @param array<string,mixed>|null $schema
     * @param int $maxOutputTokens
     * @throws InvalidRequestException
     */
    public function __construct(
        SchemaRulesInterface $schemaRules,
        private readonly string $instructions,
        private readonly string $input,
        private readonly ?array $schema = null,
        private readonly int $maxOutputTokens = self::DEFAULT_MAX_OUTPUT_TOKENS
    ) {
        if (!mb_check_encoding($instructions, 'UTF-8')
            || trim($instructions) === ''
            || mb_strlen($instructions, 'UTF-8') > self::MAX_INSTRUCTIONS_LENGTH
        ) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INSTRUCTIONS,
                sprintf('Writing instructions must be 1-%d characters of UTF-8 text.', self::MAX_INSTRUCTIONS_LENGTH)
            );
        }
        if (!mb_check_encoding($input, 'UTF-8') || strlen($input) > self::MAX_INPUT_BYTES) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_INPUT,
                sprintf('A writing input must be UTF-8 text of at most %d bytes.', self::MAX_INPUT_BYTES)
            );
        }
        if ($maxOutputTokens < 1 || $maxOutputTokens > self::MAX_OUTPUT_TOKENS) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MAX_OUTPUT_TOKENS,
                sprintf('The output cap must be 1-%d tokens, %d given.', self::MAX_OUTPUT_TOKENS, $maxOutputTokens)
            );
        }
        if ($schema !== null) {
            $schemaRules->assertSupported($schema);
        }
    }

    /**
     * @inheritDoc
     */
    public function getInstructions(): string
    {
        return $this->instructions;
    }

    /**
     * @inheritDoc
     */
    public function getInput(): string
    {
        return $this->input;
    }

    /**
     * @inheritDoc
     */
    public function getSchema(): ?array
    {
        return $this->schema;
    }

    /**
     * @inheritDoc
     */
    public function getMaxOutputTokens(): int
    {
        return $this->maxOutputTokens;
    }
}
