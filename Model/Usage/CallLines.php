<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;

/**
 * Turns a journal row into the line the admin reads.
 *
 * A row is one the journal wrote; an outcome or a price source it does not know (a value written by a later
 * version, or by hand) reads as `failed` and as unknown, so one odd row never hides a page.
 *
 * @phpstan-import-type CallRow from CallLogStoreInterface
 */
class CallLines
{
    /**
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * The line of a row
     *
     * @param CallRow $row
     * @return CallLine
     */
    public function fromRow(array $row): CallLine
    {
        $source = $row['cost_source'] === null ? null : PriceSource::tryFrom($row['cost_source']);

        return $this->figures->callLine(
            $row['call_id'],
            $row['created_at'],
            $row['feature_key'],
            $row['provider_code'],
            $row['model'],
            Outcome::tryFrom($row['outcome']) ?? Outcome::Failed,
            $row['reason'],
            $row['input_tokens'],
            $row['output_tokens'],
            $row['duration_ms'],
            $source !== null && $row['cost_estimated'],
            $row['actor'],
            $row['subject'],
            $source === null ? null : $row['cost_nano'],
            $source,
            $row['actor_user_id']
        );
    }
}
