<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\CallListenerInterface;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;

/**
 * A call listener that writes down the calls it hears of under its name, or throws when the test says so
 */
class CallListener implements CallListenerInterface
{
    /**
     * @param string $name
     * @param HeardCalls $heard shared between listeners, so the order shows
     * @param \Throwable|null $failure what onCall() throws after writing the call down; nothing when null
     */
    public function __construct(
        private readonly string $name,
        private readonly HeardCalls $heard,
        private readonly ?\Throwable $failure = null
    ) {
    }

    public function onCall(CallRecordInterface $call): void
    {
        $this->heard->calls[] = $this->name . ' ' . $call->getFeatureKey();
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
