<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\Llm\Api\Data\ConnectionTestResultInterface;
use Hryvinskyi\Llm\Model\Connection\TestWording;

/**
 * What the wizard's test endpoint answers about a connection test: the reason codes, the model ids, and the three
 * phrases the settings screens print, in the reader's language.
 *
 * It carries what the test result carries and nothing of what the endpoint answered: no status, no header, no body,
 * no text the provider wrote. The key the test was run with is not part of a result, so it cannot be in the answer.
 *
 * @phpstan-type Answer array{
 *     successful: bool,
 *     reason: string,
 *     refusal: string|null,
 *     origin: string,
 *     listed: bool,
 *     models: list<string>,
 *     word: string,
 *     note: string,
 *     line: string
 * }
 */
class TestAnswer
{
    /**
     * @param TestWording $wording
     */
    public function __construct(
        private readonly TestWording $wording
    ) {
    }

    /**
     * The answer to a test of a provider
     *
     * @param ConnectionTestResultInterface $result
     * @param string $providerCode The provider that was tested
     * @return Answer
     */
    public function of(ConnectionTestResultInterface $result, string $providerCode): array
    {
        return [
            'successful' => $result->isSuccessful(),
            'reason' => $result->getReason()->value,
            'refusal' => $result->getRefusal()?->value,
            'origin' => $result->getOrigin(),
            'listed' => $result->isListed(),
            'models' => $result->getModels(),
            'word' => $this->wording->wordFor($result)->render(),
            'note' => $this->wording->noteFor($result, $providerCode)->render(),
            'line' => $this->wording->lineFor($result)->render(),
        ];
    }
}
