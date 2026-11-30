<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Model\Usage\CallLogStoreInterface;

/**
 * Journal lines held in memory and read the way the table reads them: newest first, by keyset on the id
 *
 * @phpstan-import-type CallRow from CallLogStoreInterface
 */
class CallLogStore implements CallLogStoreInterface
{
    /**
     * @var array<int, array{line: CallRow, request_text: string|null, answer_text: string|null}> by id
     */
    public array $rows = [];

    /**
     * @var list<array{bool, string, int|null, int}> every page asked: failed only, feature, before, limit
     */
    public array $pages = [];

    /**
     * Add a line; what the test leaves out is that of an answered, unpriced call nobody named
     *
     * @param int $callId
     * @param array<string, mixed> $line
     * @param string|null $requestText
     * @param string|null $answerText
     * @return void
     */
    public function add(int $callId, array $line = [], ?string $requestText = null, ?string $answerText = null): void
    {
        /** @var CallRow $row */
        $row = array_merge([
            'call_id' => $callId,
            'created_at' => '2026-11-14 13:58:40',
            'feature_key' => 'test_feature',
            'provider_code' => 'test_provider',
            'model' => 'test-model',
            'outcome' => 'answered',
            'reason' => '',
            'input_tokens' => 342,
            'output_tokens' => 58,
            'duration_ms' => 1400,
            'cost_nano' => null,
            'cost_estimated' => false,
            'cost_source' => null,
            'actor' => '',
            'actor_user_id' => null,
            'subject' => '',
        ], $line);
        $this->rows[$callId] = ['line' => $row, 'request_text' => $requestText, 'answer_text' => $answerText];
    }

    public function page(bool $failedOnly, string $featureKey, ?int $beforeCallId, int $limit): array
    {
        $this->pages[] = [$failedOnly, $featureKey, $beforeCallId, $limit];
        krsort($this->rows);
        $lines = [];
        foreach ($this->rows as $callId => $row) {
            $line = $row['line'];
            if (($beforeCallId !== null && $callId >= $beforeCallId)
                || ($failedOnly && $line['outcome'] === 'answered')
                || ($featureKey !== '' && $line['feature_key'] !== $featureKey)
            ) {
                continue;
            }
            $lines[] = $line;
            if (count($lines) === $limit) {
                break;
            }
        }

        return $lines;
    }

    public function find(int $callId): ?array
    {
        return $this->rows[$callId] ?? null;
    }

    public function lastOf(string $providerCode): ?array
    {
        krsort($this->rows);
        foreach ($this->rows as $row) {
            if ($row['line']['provider_code'] === $providerCode) {
                return ['created_at' => $row['line']['created_at'], 'outcome' => $row['line']['outcome']];
            }
        }

        return null;
    }
}
