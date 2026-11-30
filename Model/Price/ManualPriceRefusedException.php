<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Price;

/**
 * Manual prices are refused when they are saved.
 *
 * Carries the reason, the row it was found in (counted from 1, as the merchant sees the rows) and the row's model
 * id when it is a model name. The message is plain English for a log and is never translated; the field's backend
 * model shows its own wording for the reason.
 */
class ManualPriceRefusedException extends \InvalidArgumentException
{
    /**
     * @param ManualPriceRefusal $reason
     * @param int $row the row, counted from 1; 0 when the refusal is about the rows together
     * @param string $model the row's model id when it is a model name; empty otherwise
     * @param string $message
     */
    public function __construct(
        private readonly ManualPriceRefusal $reason,
        private readonly int $row,
        private readonly string $model,
        string $message
    ) {
        parent::__construct($message);
    }

    /**
     * The machine-readable reason
     *
     * @return ManualPriceRefusal
     */
    public function getReason(): ManualPriceRefusal
    {
        return $this->reason;
    }

    /**
     * The row the refusal was found in, counted from 1; 0 when it is about the rows together
     *
     * @return int
     */
    public function getRow(): int
    {
        return $this->row;
    }

    /**
     * The row's model id when it is a model name; empty otherwise
     *
     * @return string
     */
    public function getModel(): string
    {
        return $this->model;
    }
}
