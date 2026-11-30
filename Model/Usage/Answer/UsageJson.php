<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Http\JsonAnswerInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Exception\NoSuchEntityException;

/**
 * Answers the Usage page's endpoints with JSON the way the wizard package answers its own — the work's data, 400 with
 * the reason of a refused request, 500 for anything else, logged — and adds what this page needs: a request for
 * something the journal does not hold answers 404 `{"error": "not_found"}`, and no answer is ever stored by a cache
 *
 * Every string goes out as JSON data; nothing is sent as markup.
 */
class UsageJson
{
    /**
     * The reason a request for something the journal does not hold is answered with
     */
    public const NOT_FOUND = 'not_found';

    /**
     * The status of that answer
     */
    private const NOT_FOUND_STATUS = 404;

    /**
     * @param JsonAnswerInterface $jsonAnswer
     */
    public function __construct(
        private readonly JsonAnswerInterface $jsonAnswer
    ) {
    }

    /**
     * Run an endpoint's work and answer with its outcome
     *
     * @param string $endpoint The endpoint's name, logged with a failure
     * @param callable $work Reads the request and runs the use case; returns the answer's data
     * @phpstan-param callable(): mixed $work
     * @return Json
     */
    public function answer(string $endpoint, callable $work): Json
    {
        $found = true;
        $json = $this->jsonAnswer->answer($endpoint, static function () use ($work, &$found): mixed {
            try {
                return $work();
            } catch (NoSuchEntityException) {
                $found = false;

                return ['error' => self::NOT_FOUND];
            }
        });
        if (!$found) {
            $json->setHttpResponseCode(self::NOT_FOUND_STATUS);
        }
        $json->setHeader('Cache-Control', 'no-store', true);

        return $json;
    }
}
