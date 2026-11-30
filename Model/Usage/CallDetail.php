<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

/**
 * One journal line with what was sent and what came back; built through UsageFiguresFactoryInterface
 *
 * A writing's request is split into its input and its instructions; any other request (a decision's, or a
 * text the journal cut) is the input as a whole, without instructions.
 */
class CallDetail
{
    /**
     * @param CallLine $line
     * @param bool $textsPurged
     * @param string|null $input
     * @param string|null $instructions
     * @param string|null $answer
     */
    public function __construct(
        private readonly CallLine $line,
        private readonly bool $textsPurged,
        private readonly ?string $input = null,
        private readonly ?string $instructions = null,
        private readonly ?string $answer = null
    ) {
    }

    /**
     * The line itself
     *
     * @return CallLine
     */
    public function getLine(): CallLine
    {
        return $this->line;
    }

    /**
     * Whether the texts are gone because they outlived the days texts are kept
     *
     * @return bool
     */
    public function areTextsPurged(): bool
    {
        return $this->textsPurged;
    }

    /**
     * What was sent: a writing's input or the whole request; null when not kept
     *
     * @return string|null
     */
    public function getInput(): ?string
    {
        return $this->input;
    }

    /**
     * A writing's instructions; null for anything else or when not kept
     *
     * @return string|null
     */
    public function getInstructions(): ?string
    {
        return $this->instructions;
    }

    /**
     * What came back; null when not kept, and always for a call that was not answered
     *
     * @return string|null
     */
    public function getAnswer(): ?string
    {
        return $this->answer;
    }
}
