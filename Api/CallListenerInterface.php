<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Api;

use Hryvinskyi\Llm\Api\Data\CallRecordInterface;

/**
 * Hears of every call to a model that got as far as a provider, whatever its outcome.
 *
 * A module adds a listener as an item of the `listeners` argument of Hryvinskyi\Llm\Model\Journal\CallListeners in
 * its global `etc/di.xml`. Listeners are told one after another, each on its own: one that throws is logged and the
 * others are still told, and the call goes on as if nothing had happened. A listener is told after the call ended,
 * in the process that made it, so it does its work quickly or hands it on.
 *
 * @api
 */
interface CallListenerInterface
{
    /**
     * React to a call that ended
     *
     * @param CallRecordInterface $call
     * @return void
     */
    public function onCall(CallRecordInterface $call): void;
}
