<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Magento\Framework\Exception\LocalizedException;

/**
 * Reads journal lines for the admin, newest first; never writes
 *
 * @phpstan-type CallRow array{
 *     call_id: int,
 *     created_at: string,
 *     feature_key: string,
 *     provider_code: string,
 *     model: string,
 *     outcome: string,
 *     reason: string,
 *     input_tokens: int,
 *     output_tokens: int,
 *     duration_ms: int,
 *     cost_nano: int|null,
 *     cost_estimated: bool,
 *     cost_source: string|null,
 *     actor: string,
 *     actor_user_id: int|null,
 *     subject: string
 * }
 * @phpstan-type CallTextsRow array{line: CallRow, request_text: string|null, answer_text: string|null}
 */
interface CallLogStoreInterface
{
    /**
     * At most a number of lines with an id below a given one, newest first, without their texts
     *
     * Keyset pagination by the line's id: no offset, so a page costs the same however deep it is.
     *
     * @param bool $failedOnly only lines whose call was not answered
     * @param string $featureKey empty for every feature
     * @param int|null $beforeCallId null for the newest lines
     * @param int $limit 1 or more
     * @return list<CallRow>
     * @throws LocalizedException when the table cannot be reached
     */
    public function page(bool $failedOnly, string $featureKey, ?int $beforeCallId, int $limit): array;

    /**
     * One line with its texts; null when there is none with the id
     *
     * @param int $callId
     * @return CallTextsRow|null
     * @throws LocalizedException when the table cannot be reached
     */
    public function find(int $callId): ?array;

    /**
     * When the newest line of a provider was written and how its call ended; null when it has none
     *
     * @param string $providerCode
     * @return array{created_at: string, outcome: string}|null
     * @throws LocalizedException when the table cannot be reached
     */
    public function lastOf(string $providerCode): ?array;
}
