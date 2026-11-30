<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Controller\Adminhtml\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Http\JsonAnswerInterface;
use Hryvinskyi\AdminSetupWizard\Api\Http\JsonBodyInterface;
use Hryvinskyi\Llm\Model\Wizard\FeaturesItem;
use Hryvinskyi\Llm\Model\Wizard\FeaturesRequestReader;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSaver;
use Hryvinskyi\Llm\Model\Wizard\FeaturesSlice;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Saves the setup wizard's features item and answers its new slice
 *
 * The body is JSON, `{"features": [{"key": text, "enabled": bool, "tier": "default"|"stronger", "dailyLimit":
 * whole number|null}]}`; a daily limit left null keeps the stored one, and a provider the configuration page pinned
 * a feature to stays. The same body sent twice leaves the same rows. The answer is the item's slice read after the
 * save. A refused request answers 400 `{"error": reason}`.
 */
class SaveFeatures extends Action implements HttpPostActionInterface
{
    /**
     * The access rule of the wizard's features
     */
    public const ADMIN_RESOURCE = FeaturesItem::ACL_RESOURCE;

    /**
     * @param Context $context
     * @param JsonBodyInterface $jsonBody
     * @param FeaturesRequestReader $requestReader
     * @param FeaturesSaver $saver
     * @param FeaturesSlice $slice
     * @param JsonAnswerInterface $jsonAnswer
     */
    public function __construct(
        Context $context,
        private readonly JsonBodyInterface $jsonBody,
        private readonly FeaturesRequestReader $requestReader,
        private readonly FeaturesSaver $saver,
        private readonly FeaturesSlice $slice,
        private readonly JsonAnswerInterface $jsonAnswer
    ) {
        parent::__construct($context);
    }

    /**
     * Save the features the body describes and answer the item's slice after the save
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->jsonAnswer->answer('saveFeatures', function (): array {
            $this->saver->save($this->requestReader->read($this->jsonBody->read($this->getRequest())));

            return $this->slice->build();
        });
    }
}
