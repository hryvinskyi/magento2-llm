<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;
use Hryvinskyi\Llm\Api\Data\UsageInterface;
use Hryvinskyi\Llm\Api\Data\WritingResultInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * How a writing ended, valid by construction; built through WritingResultFactoryInterface
 */
class WritingResult implements WritingResultInterface
{
    /**
     * @param Outcome $outcome
     * @param UsageInterface $usage
     * @param string $text
     * @param array<string,mixed>|null $data
     * @param string $provider
     * @param string $model
     * @param string $reason why it was not answered: empty or a code matching Outcome::REASON_PATTERN; empty when
     *     answered
     * @throws InvalidRequestException
     */
    public function __construct(
        private readonly Outcome $outcome,
        private readonly UsageInterface $usage,
        private readonly string $text = '',
        private readonly ?array $data = null,
        private readonly string $provider = '',
        private readonly string $model = '',
        private readonly string $reason = ''
    ) {
        if ($provider !== '' && preg_match(ProviderInterface::CODE_PATTERN, $provider) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                sprintf('A provider code must be empty or match %s.', ProviderInterface::CODE_PATTERN)
            );
        }
        if ($model !== '' && preg_match(ProviderInterface::MODEL_PATTERN, $model) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_MODEL,
                sprintf('A model name must be empty or match %s.', ProviderInterface::MODEL_PATTERN)
            );
        }
        if (!$outcome->isAnswered() && ($text !== '' || $data !== null)) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OUTCOME,
                sprintf('A writing that ended %s holds no text and no data.', $outcome->value)
            );
        }
        if ($outcome->isAnswered() && $text === '') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_OUTCOME,
                'An answered writing holds the text the model wrote; an empty answer is not an answer.'
            );
        }
        if ($reason !== '' && preg_match(Outcome::REASON_PATTERN, $reason) !== 1) {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                sprintf('A reason must be empty or a code matching %s.', Outcome::REASON_PATTERN)
            );
        }
        if ($outcome->isAnswered() && $reason !== '') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_CALL_REASON,
                'An answered writing has no reason.'
            );
        }
        if ($outcome->isAnswered() && $provider === '') {
            throw new InvalidRequestException(
                InvalidRequestException::REASON_PROVIDER,
                'An answered writing names the provider that answered.'
            );
        }
    }

    /**
     * @inheritDoc
     */
    public function getOutcome(): Outcome
    {
        return $this->outcome;
    }

    /**
     * @inheritDoc
     */
    public function getReason(): string
    {
        return $this->reason;
    }

    /**
     * @inheritDoc
     */
    public function getText(): string
    {
        return $this->text;
    }

    /**
     * @inheritDoc
     */
    public function getData(): ?array
    {
        return $this->data;
    }

    /**
     * @inheritDoc
     */
    public function getUsage(): UsageInterface
    {
        return $this->usage;
    }

    /**
     * @inheritDoc
     */
    public function getProvider(): string
    {
        return $this->provider;
    }

    /**
     * @inheritDoc
     */
    public function getModel(): string
    {
        return $this->model;
    }
}
