<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\ResourceModel;

use Hryvinskyi\Llm\Model\Money\SpendNoticeStoreInterface;
use Hryvinskyi\Llm\Model\Money\SpendRetentionInterface;
use Hryvinskyi\Llm\Model\Money\SpendStoreInterface;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;

/**
 * The money of each UTC month: one spend row per month, and the reservations of calls in flight.
 *
 * A reservation is decided in one transaction that starts by locking the month's row
 * (`SELECT spent_nano … FOR UPDATE`): the reservations are summed and the new one inserted only while that lock is
 * held. A second process reserving for the same month waits on the lock until the first commits, and then sums the
 * first's reservation. Both reads lock what they read, so they see the latest committed rows even when an older
 * snapshot is open on the connection. Settling locks the same row first too (`UPDATE … spent_nano + ?`), before it
 * deletes the reservation, so the two never take their locks in opposite orders. The row lock is what keeps two
 * processes apart, not a named lock.
 *
 * The month's row is made sure to exist before each transaction, by an insert that leaves an existing row as it is,
 * so the lock always has a row to take. The platform's adapter runs a statement again after a lost connection only
 * when no transaction is open, so nothing inside a transaction is counted twice.
 */
class Spend extends AbstractDb implements SpendStoreInterface, SpendNoticeStoreInterface, SpendRetentionInterface
{
    public const TABLE = 'hryvinskyi_llm_spend';
    public const MONTH = 'month';
    public const SPENT_NANO = 'spent_nano';
    public const WARNED_AT = 'warned_at';
    public const REACHED_AT = 'reached_at';

    public const RESERVATION_TABLE = 'hryvinskyi_llm_spend_reservation';
    public const RESERVATION_ID = 'reservation_id';
    public const AMOUNT_NANO = 'amount_nano';
    public const EXPIRES_AT = 'expires_at';

    /**
     * The month is the key; the table has no generated id
     *
     * @var bool
     */
    protected $_isPkAutoIncrement = false;

    /**
     * Bind the resource to its table
     *
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(self::TABLE, self::MONTH);
    }

    /**
     * @inheritDoc
     */
    public function reserve(
        string $month,
        int $amountNano,
        int $budgetNano,
        string $now,
        string $expiresAt
    ): ?int {
        $connection = $this->writableConnection();
        $this->openMonth($connection, $month);
        $connection->beginTransaction();
        try {
            $spent = $this->amount($connection->fetchOne(
                $connection->select()
                    ->from($this->getMainTable(), [self::SPENT_NANO])
                    ->where(self::MONTH . ' = ?', $month)
                    ->forUpdate(true)
            ));
            $reserved = $this->liveReservations($connection, $month, $now, true);
            if ($amountNano > $budgetNano - $spent - $reserved) {
                $connection->commit();

                return null;
            }
            $connection->insert($this->reservationTable(), [
                self::MONTH => $month,
                self::AMOUNT_NANO => $amountNano,
                self::EXPIRES_AT => $expiresAt,
            ]);
            $reservationId = $this->amount($connection->fetchOne('SELECT LAST_INSERT_ID()'));
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return $reservationId;
    }

    /**
     * @inheritDoc
     */
    public function settle(?int $reservationId, string $month, int $costNano): int
    {
        $connection = $this->writableConnection();
        $this->openMonth($connection, $month);
        $connection->beginTransaction();
        try {
            $connection->query(
                sprintf(
                    'UPDATE %1$s SET %2$s = %2$s + ? WHERE %3$s = ?',
                    $connection->quoteIdentifier($this->getMainTable()),
                    $connection->quoteIdentifier(self::SPENT_NANO),
                    $connection->quoteIdentifier(self::MONTH)
                ),
                [$costNano, $month]
            );
            if ($reservationId !== null) {
                $connection->delete($this->reservationTable(), [self::RESERVATION_ID . ' = ?' => $reservationId]);
            }
            $spent = $this->spentOn($connection, $month);
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }

        return $spent;
    }

    /**
     * @inheritDoc
     */
    public function release(int $reservationId): void
    {
        $this->writableConnection()->delete(
            $this->reservationTable(),
            [self::RESERVATION_ID . ' = ?' => $reservationId]
        );
    }

    /**
     * @inheritDoc
     */
    public function spent(string $month): int
    {
        return $this->spentOn($this->writableConnection(), $month);
    }

    /**
     * @inheritDoc
     */
    public function reserved(string $month, string $now): int
    {
        return $this->liveReservations($this->writableConnection(), $month, $now, false);
    }

    /**
     * @inheritDoc
     */
    public function claimWarning(string $month, string $at): bool
    {
        return $this->claim(self::WARNED_AT, $month, $at);
    }

    /**
     * @inheritDoc
     */
    public function claimReached(string $month, string $at): bool
    {
        return $this->claim(self::REACHED_AT, $month, $at);
    }

    /**
     * @inheritDoc
     */
    public function deleteReservationsExpiredBy(string $at, int $limit): int
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'DELETE FROM %s WHERE %s <= ? LIMIT %d',
                $connection->quoteIdentifier($this->reservationTable()),
                $connection->quoteIdentifier(self::EXPIRES_AT),
                max(1, $limit)
            ),
            [$at]
        );

        return $statement->rowCount();
    }

    /**
     * @inheritDoc
     */
    public function deleteMonthsBefore(string $month, int $limit): int
    {
        $connection = $this->writableConnection();
        $statement = $connection->query(
            sprintf(
                'DELETE FROM %s WHERE %s < ? LIMIT %d',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier(self::MONTH),
                max(1, $limit)
            ),
            [$month]
        );

        return $statement->rowCount();
    }

    /**
     * Mark a notice column of the month's row when it is not marked yet; whether this statement marked it
     *
     * @param string $column
     * @param string $month
     * @param string $at
     * @return bool
     * @throws LocalizedException
     */
    private function claim(string $column, string $month, string $at): bool
    {
        $connection = $this->writableConnection();
        $this->openMonth($connection, $month);
        $statement = $connection->query(
            sprintf(
                'UPDATE %1$s SET %2$s = ? WHERE %3$s = ? AND %2$s IS NULL',
                $connection->quoteIdentifier($this->getMainTable()),
                $connection->quoteIdentifier($column),
                $connection->quoteIdentifier(self::MONTH)
            ),
            [$at, $month]
        );

        return $statement->rowCount() === 1;
    }

    /**
     * Make sure the month's row exists, with nothing spent when it is new; a row that exists is left as it is
     *
     * @param AdapterInterface $connection
     * @param string $month
     * @return void
     */
    private function openMonth(AdapterInterface $connection, string $month): void
    {
        $connection->insertOnDuplicate(
            $this->getMainTable(),
            [self::MONTH => $month, self::SPENT_NANO => 0],
            [self::MONTH]
        );
    }

    /**
     * The month's spend; 0 when it has no row
     *
     * @param AdapterInterface $connection
     * @param string $month
     * @return int
     */
    private function spentOn(AdapterInterface $connection, string $month): int
    {
        return $this->amount($connection->fetchOne(
            $connection->select()
                ->from($this->getMainTable(), [self::SPENT_NANO])
                ->where(self::MONTH . ' = ?', $month)
        ));
    }

    /**
     * The sum of the month's reservations that expire after a moment, read with locks when deciding a reservation
     *
     * @param AdapterInterface $connection
     * @param string $month
     * @param string $now
     * @param bool $locking
     * @return int
     */
    private function liveReservations(AdapterInterface $connection, string $month, string $now, bool $locking): int
    {
        return $this->amount($connection->fetchOne(
            $connection->select()
                ->from($this->reservationTable(), ['total' => 'COALESCE(SUM(' . self::AMOUNT_NANO . '), 0)'])
                ->where(self::MONTH . ' = ?', $month)
                ->where(self::EXPIRES_AT . ' > ?', $now)
                ->forUpdate($locking)
        ));
    }

    /**
     * An amount the database returned; 0 when there is none
     *
     * @param mixed $value
     * @return int
     */
    private function amount(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * The reservations' table, with the installation's prefix
     *
     * @return string
     */
    private function reservationTable(): string
    {
        return $this->getTable(self::RESERVATION_TABLE);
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
            throw new LocalizedException(__('The tables of the AI monthly budget cannot be reached.'));
        }

        return $connection;
    }
}
