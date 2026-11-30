<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker;

use Hryvinskyi\Llm\Api\Data\CallContextInterface;
use Hryvinskyi\Llm\Api\Data\WritingRequestInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\TextWriterInterface;

/**
 * Asks for a writing for a writing feature through the flow every call runs through, with the writing's part of
 * a call
 */
class TextWriter implements TextWriterInterface
{
    /**
     * @param CallFlow $flow
     * @param AbilityCallInterface<WritingRequestInterface,WritingResultInterface> $writing
     */
    public function __construct(
        private readonly CallFlow $flow,
        private readonly AbilityCallInterface $writing
    ) {
    }

    /**
     * @inheritDoc
     */
    public function write(
        string $featureKey,
        WritingRequestInterface $request,
        ?CallContextInterface $context = null
    ): WritingResultInterface {
        return $this->flow->run($featureKey, $request, $this->writing, $context);
    }
}
