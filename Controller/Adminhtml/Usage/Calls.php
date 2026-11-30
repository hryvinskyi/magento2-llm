<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Controller\Adminhtml\Usage;

use Hryvinskyi\Llm\Model\Usage\Answer\CallsAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageAccess;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageJson;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageQuery;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Answers a page of the Usage page's request log: `?filter=all|failed&feature=<key>&before=<id>&size=<n>`, each
 * optional
 *
 * The answer is CallsAnswer's. A value outside its rule answers 400 with UsageQuery's reason.
 */
class Calls extends Action implements HttpGetActionInterface
{
    /**
     * The access rule of the page's read endpoints
     */
    public const ADMIN_RESOURCE = UsageAccess::VIEW_RESOURCE;

    /**
     * @param Context $context
     * @param UsageQuery $query
     * @param CallsAnswer $calls
     * @param UsageJson $json
     */
    public function __construct(
        Context $context,
        private readonly UsageQuery $query,
        private readonly CallsAnswer $calls,
        private readonly UsageJson $json
    ) {
        parent::__construct($context);
    }

    /**
     * Answer the page of the log the request asks for
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->json->answer('usageCalls', function (): array {
            $query = $this->query->calls($this->getRequest()->getParams());

            return $this->calls->page($query['filter'], $query['before'], $query['size']);
        });
    }
}
