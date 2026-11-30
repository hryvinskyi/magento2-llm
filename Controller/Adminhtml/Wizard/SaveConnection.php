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
use Hryvinskyi\Llm\Model\Wizard\ConnectionItem;
use Hryvinskyi\Llm\Model\Wizard\ConnectionRequestReader;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSaverInterface;
use Hryvinskyi\Llm\Model\Wizard\ConnectionSliceInterface;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Saves the setup wizard's connection item and answers its new slice
 *
 * The body is JSON, `{"provider": code, "endpoint"?: text, "credential"?: text, "model"?: text, "strongModel"?:
 * text}`; a field left out keeps what is stored. The connection is written in one save, so a key is bound to the
 * endpoint saved beside it; the same body sent twice leaves the same rows. The answer is the item's slice read after
 * the save, which says whether a key is set and never what it is. A refused request writes nothing and answers 400
 * `{"error": reason}`.
 */
class SaveConnection extends Action implements HttpPostActionInterface
{
    /**
     * The access rule of the wizard's connection
     */
    public const ADMIN_RESOURCE = ConnectionItem::ACL_RESOURCE;

    /**
     * @param Context $context
     * @param JsonBodyInterface $jsonBody
     * @param ConnectionRequestReader $requestReader
     * @param ConnectionSaverInterface $saver
     * @param ConnectionSliceInterface $slice
     * @param JsonAnswerInterface $jsonAnswer
     */
    public function __construct(
        Context $context,
        private readonly JsonBodyInterface $jsonBody,
        private readonly ConnectionRequestReader $requestReader,
        private readonly ConnectionSaverInterface $saver,
        private readonly ConnectionSliceInterface $slice,
        private readonly JsonAnswerInterface $jsonAnswer
    ) {
        parent::__construct($context);
    }

    /**
     * Save the connection the body describes and answer the item's slice after the save
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->jsonAnswer->answer('saveConnection', function (): array {
            $this->saver->save($this->requestReader->forSave($this->jsonBody->read($this->getRequest())));

            return $this->slice->build();
        });
    }
}
