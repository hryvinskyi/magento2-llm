<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Clock;

/**
 * Creates dates through the factory Magento generates for PHP's DateTimeImmutable.
 *
 * The date is made from the `@seconds` form, which PHP always reads as UTC, whatever the time zone of PHP or the
 * store.
 */
class MomentFactoryAdapter implements MomentFactoryInterface
{
    /**
     * @param \DateTimeImmutableFactory $dates
     */
    public function __construct(
        private readonly \DateTimeImmutableFactory $dates
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(int $moment): \DateTimeImmutable
    {
        return $this->dates->create(['datetime' => '@' . $moment]);
    }
}
