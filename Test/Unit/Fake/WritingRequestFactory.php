<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Data\WritingRequestFactoryInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Model\Data\WritingRequest;
use Hryvinskyi\Llm\Model\Schema\SchemaRules;

/**
 * Builds real writing requests, checked by the real schema rules, without the object manager
 */
class WritingRequestFactory implements WritingRequestFactoryInterface
{
    public function create(
        string $instructions,
        string $input,
        ?array $schema = null,
        int $maxOutputTokens = WritingRequestInterface::DEFAULT_MAX_OUTPUT_TOKENS
    ): WritingRequestInterface {
        return new WritingRequest(new SchemaRules(), $instructions, $input, $schema, $maxOutputTokens);
    }
}
