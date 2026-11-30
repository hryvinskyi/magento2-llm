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
 * A call listener that keeps every record it is told of
 */
class RecordingListener implements CallListenerInterface
{
    /**
     * @var list<CallRecordInterface>
     */
    public array $records = [];

    public function onCall(CallRecordInterface $call): void
    {
        $this->records[] = $call;
    }
}
