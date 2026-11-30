<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Controller\Adminhtml\Usage;

use Hryvinskyi\Llm\Model\Usage\Answer\CallAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageAccess;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageJson;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageQuery;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Answers one request of the Usage page's log with what was sent and what came back: `?id=<id>`
 *
 * The answer is CallAnswer's. An id that is not a whole number above 0 answers 400 `{"error": "id"}`; one the journal
 * does not hold answers 404 `{"error": "not_found"}`.
 */
class Call extends Action implements HttpGetActionInterface
{
    /**
     * The access rule of the page's read endpoints, the texts of a request included
     */
    public const ADMIN_RESOURCE = UsageAccess::VIEW_RESOURCE;

    /**
     * @param Context $context
     * @param UsageQuery $query
     * @param CallAnswer $call
     * @param UsageJson $json
     */
    public function __construct(
        Context $context,
        private readonly UsageQuery $query,
        private readonly CallAnswer $call,
        private readonly UsageJson $json
    ) {
        parent::__construct($context);
    }

    /**
     * Answer the request the id names
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->json->answer('usageCall', function (): array {
            return $this->call->get($this->query->callId($this->getRequest()->getParams()));
        });
    }
}
