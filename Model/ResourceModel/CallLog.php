<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Model\Usage\CallLogStoreInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * Reads the call journal's table for the admin; the journal itself (Call) is the only writer.
 *
 * A page is a keyset query: `WHERE call_id < ? … ORDER BY call_id DESC LIMIT n`, walked backwards on the primary
 * key, so a deep page costs what the first does. The failed filter is `outcome <> 'answered'`, served by the index
 * on (outcome, created_at); one feature by the index on (feature_key, created_at).
 *
 * @phpstan-import-type CallRow from CallLogStoreInterface
 * @phpstan-import-type CallTextsRow from CallLogStoreInterface
 */
class CallLog extends AbstractDb implements CallLogStoreInterface
{
    /**
     * The columns of a line without its texts
     */
    private const LINE_COLUMNS = [
        Call::CALL_ID,
        Call::CREATED_AT,
        Call::FEATURE_KEY,
        Call::PROVIDER_CODE,
        Call::MODEL,
        Call::OUTCOME,
        Call::REASON,
        Call::INPUT_TOKENS,
        Call::OUTPUT_TOKENS,
        Call::DURATION_MS,
        Call::COST_NANO,
        Call::COST_ESTIMATED,
        Call::COST_SOURCE,
        Call::ACTOR,
        Call::ACTOR_USER_ID,
        Call::SUBJECT,
    ];

    /**
     * Bind the resource to the journal's table
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(Call::TABLE, Call::CALL_ID);
    }

    /**
     * @inheritDoc
     */
    public function page(bool $failedOnly, string $featureKey, ?int $beforeCallId, int $limit): array
    {
        $connection = $this->readableConnection();
        $select = $connection->select()
            ->from($this->getMainTable(), self::LINE_COLUMNS)
            ->order(Call::CALL_ID . ' DESC')
            ->limit(max(1, $limit));
        if ($failedOnly) {
            $select->where(Call::OUTCOME . ' <> ?', Outcome::Answered->value);
        }
        if ($featureKey !== '') {
            $select->where(Call::FEATURE_KEY . ' = ?', $featureKey);
        }
        if ($beforeCallId !== null) {
            $select->where(Call::CALL_ID . ' < ?', $beforeCallId);
        }
        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            if (is_array($row)) {
                $rows[] = $this->lineOf($row);
            }
        }

        return $rows;
    }

    /**
     * @inheritDoc
     */
    public function find(int $callId): ?array
    {
        $connection = $this->readableConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->getMainTable(), [...self::LINE_COLUMNS, Call::REQUEST_TEXT, Call::ANSWER_TEXT])
                ->where(Call::CALL_ID . ' = ?', $callId)
        );
        if (!is_array($row)) {
            return null;
        }

        return [
            'line' => $this->lineOf($row),
            'request_text' => $this->nullableText($row[Call::REQUEST_TEXT] ?? null),
            'answer_text' => $this->nullableText($row[Call::ANSWER_TEXT] ?? null),
        ];
    }

    /**
     * @inheritDoc
     */
    public function lastOf(string $providerCode): ?array
    {
        $connection = $this->readableConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($this->getMainTable(), [Call::CREATED_AT, Call::OUTCOME])
                ->where(Call::PROVIDER_CODE . ' = ?', $providerCode)
                ->order(Call::CALL_ID . ' DESC')
                ->limit(1)
        );
        if (!is_array($row)) {
            return null;
        }

        return [
            'created_at' => $this->text($row[Call::CREATED_AT] ?? null),
            'outcome' => $this->text($row[Call::OUTCOME] ?? null),
        ];
    }

    /**
     * A line as the database returned it, typed
     *
     * @param array<mixed> $row
     * @return CallRow
     */
    private function lineOf(array $row): array
    {
        return [
            'call_id' => $this->number($row[Call::CALL_ID] ?? null),
            'created_at' => $this->text($row[Call::CREATED_AT] ?? null),
            'feature_key' => $this->text($row[Call::FEATURE_KEY] ?? null),
            'provider_code' => $this->text($row[Call::PROVIDER_CODE] ?? null),
            'model' => $this->text($row[Call::MODEL] ?? null),
            'outcome' => $this->text($row[Call::OUTCOME] ?? null),
            'reason' => $this->text($row[Call::REASON] ?? null),
            'input_tokens' => $this->number($row[Call::INPUT_TOKENS] ?? null),
            'output_tokens' => $this->number($row[Call::OUTPUT_TOKENS] ?? null),
            'duration_ms' => $this->number($row[Call::DURATION_MS] ?? null),
            'cost_nano' => $this->nullableNumber($row[Call::COST_NANO] ?? null),
            'cost_estimated' => $this->number($row[Call::COST_ESTIMATED] ?? null) === 1,
            'cost_source' => $this->nullableText($row[Call::COST_SOURCE] ?? null),
            'actor' => $this->text($row[Call::ACTOR] ?? null),
            'actor_user_id' => $this->nullableNumber($row[Call::ACTOR_USER_ID] ?? null),
            'subject' => $this->text($row[Call::SUBJECT] ?? null),
        ];
    }

    /**
     * A number the database returned; 0 when there is none
     *
     * @param mixed $value
     * @return int
     */
    private function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * A number the database returned; null when there is none
     *
     * @param mixed $value
     * @return int|null
     */
    private function nullableNumber(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * A text the database returned; empty when there is none
     *
     * @param mixed $value
     * @return string
     */
    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * A text the database returned; null when there is none
     *
     * @param mixed $value
     * @return string|null
     */
    private function nullableText(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * The resource's connection
     *
     * @return AdapterInterface
     * @throws LocalizedException when there is none
     */
    private function readableConnection(): AdapterInterface
    {
        $connection = $this->getConnection();
        if (!$connection instanceof AdapterInterface) {
            throw new LocalizedException(__('The table of the AI call journal cannot be reached.'));
        }

        return $connection;
    }
}
