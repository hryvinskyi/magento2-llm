<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Data\Factory;

use Hryvinskyi\Llm\Api\CallRecordFactoryInterface;
use Hryvinskyi\Llm\Api\Data\Ability;
use Hryvinskyi\Llm\Api\Data\CallRecordInterface;
use Hryvinskyi\Llm\Api\Data\CallRecordInterfaceFactory;
use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Api\Data\UsageInterface;

/**
 * Creates call records through the factory Magento generates for CallRecordInterface.
 *
 * A text that is not kept, a cost that is not known and a user id of nobody are left out rather than passed as
 * null, as for every nullable parameter of a value the container builds.
 */
class CallRecordFactoryAdapter implements CallRecordFactoryInterface
{
    /**
     * @param CallRecordInterfaceFactory $recordFactory
     */
    public function __construct(
        private readonly CallRecordInterfaceFactory $recordFactory
    ) {
    }

    /**
     * @inheritDoc
     */
    public function create(
        string $featureKey,
        Ability $ability,
        Outcome $outcome,
        UsageInterface $usage,
        int $durationMs,
        string $providerCode = '',
        string $model = '',
        string $reason = '',
        bool $estimated = false,
        ?string $requestText = null,
        ?string $answerText = null,
        ?int $costNano = null,
        bool $costEstimated = false,
        ?PriceSource $costSource = null,
        string $actor = '',
        ?int $actorUserId = null,
        string $subject = ''
    ): CallRecordInterface {
        $arguments = [
            'featureKey' => $featureKey,
            'ability' => $ability,
            'outcome' => $outcome,
            'usage' => $usage,
            'durationMs' => $durationMs,
            'providerCode' => $providerCode,
            'model' => $model,
            'reason' => $reason,
            'estimated' => $estimated,
            'costEstimated' => $costEstimated,
            'actor' => $actor,
            'subject' => $subject,
        ];
        if ($requestText !== null) {
            $arguments['requestText'] = $requestText;
        }
        if ($answerText !== null) {
            $arguments['answerText'] = $answerText;
        }
        if ($costNano !== null) {
            $arguments['costNano'] = $costNano;
        }
        if ($costSource !== null) {
            $arguments['costSource'] = $costSource;
        }
        if ($actorUserId !== null) {
            $arguments['actorUserId'] = $actorUserId;
        }

        return $this->recordFactory->create($arguments);
    }
}
