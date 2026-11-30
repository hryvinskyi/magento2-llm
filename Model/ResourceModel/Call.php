<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Model\Journal\CallRetentionInterface;
use Hryvinskyi\Llm\Model\Journal\CallStoreInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The call journal's table: one row per call that got as far as a provider.
 *
 * Rows are written once and never changed, except that the retention empties their texts and deletes them, oldest
 * first, a bounded number per statement so that no statement holds its locks for long.
 */
class Call extends AbstractDb implements CallStoreInterface, CallRetentionInterface
{
    public const TABLE = 'hryvinskyi_llm_call';
    public const CALL_ID = 'call_id';
    public const FEATURE_KEY = 'feature_key';
    public const ABILITY = 'ability';
    public const PROVIDER_CODE = 'provider_code';
    public const MODEL = 'model';
    public const OUTCOME = 'outcome';
    public const REASON = 'reason';
    public const IS_ESTIMATED = 'is_estimated';
    public const REQUESTS = 'requests';
    public const INPUT_TOKENS = 'input_tokens';
    public const OUTPUT_TOKENS = 'output_tokens';
    public const DURATION_MS = 'duration_ms';
    public const REQUEST_TEXT = 'request_text';
    public const ANSWER_TEXT = 'answer_text';
    public const COST_NANO = 'cost_nano';
    public const COST_ESTIMATED = 'cost_estimated';
    public const COST_SOURCE = 'cost_source';
    public const ACTOR = 'actor';
    public const ACTOR_USER_ID = 'actor_user_id';
    public const SUBJECT = 'subject';
    public const CREATED_AT = 'created_at';

    /**
     * Bind the resource to its table
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE, self::CALL_ID);
    }

    /**
     * @inheritDoc
     */
    public function append(CallRecordInterface $call, string $createdAt): void
    {
        $usage = $call->getUsage();
        $this->writableConnection()->insert($this->getMainTable(), [
            self::FEATURE_KEY => $call->getFeatureKey(),
            self::ABILITY => $call->getAbility()->value,
            self::PROVIDER_CODE => $call->getProviderCode(),
            self::MODEL => $call->getModel(),
            self::OUTCOME => $call->getOutcome()->value,
            self::REASON => $call->getReason(),
            self::IS_ESTIMATED => (int) $call->isEstimated(),
            self::REQUESTS => $usage->getRequests(),
            self::INPUT_TOKENS => $usage->getInputTokens(),
            self::OUTPUT_TOKENS => $usage->getOutputTokens(),
            self::DURATION_MS => $call->getDurationMs(),
            self::REQUEST_TEXT => $call->getRequestText(),
            self::ANSWER_TEXT => $call->getAnswerText(),
            self::COST_NANO => $call->getCostNano(),
            self::COST_ESTIMATED => (int) $call->isCostEstimated(),
            self::COST_SOURCE => $call->getCostSource()?->value,
            self::ACTOR => $call->getActor(),
            self::ACTOR_USER_ID => $call->getActorUserId(),
            self::SUBJECT => $call->getSubject(),
            self::CREATED_AT => $createdAt,
        ]);
    }

    /**
     * @inheritDoc
     */
    public function clearTextsBefore(string $before, int $limit): int
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'UPDATE %1$s SET %2$s = NULL, %3$s = NULL WHERE %4$s < ? AND (%2$s IS NOT NULL OR %3$s IS NOT NULL)'
                . ' ORDER BY %4$s LIMIT %5$d',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::REQUEST_TEXT),
                $connection->quoteIdentifier(self::ANSWER_TEXT),
                $connection->quoteIdentifier(self::CREATED_AT),
                max(1, $limit)
            ),
            [$before]
        );

        return $statement->rowCount();
    }

    /**
     * @inheritDoc
     */
    public function deleteBefore(string $before, int $limit): int
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'DELETE FROM %1$s WHERE %2$s < ? ORDER BY %2$s LIMIT %3$d',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::CREATED_AT),
                max(1, $limit)
            ),
            [$before]
        );

        return $statement->rowCount();
    }

    /**
     * The resource's connection
     *
     * @return AdapterInterface
     * @throws LocalizedException when there is none
     */
    private function writableConnection(): AdapterInterface
    {
        $connection = $this->getConnection();
        if (!$connection instanceof AdapterInterface) {
            throw new LocalizedException(__('The table of the AI call journal cannot be reached.'));
        }

        return $connection;
    }
}
