<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Controller\Adminhtml\Usage;

use Hryvinskyi\Llm\Model\Usage\Answer\SummaryAnswer;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageAccess;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageJson;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageMonths;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Answers the Usage page's summary of a month: `?month=YYYY-MM`, the current month or one of the twelve before it,
 * the current one when none is named
 *
 * The answer is SummaryAnswer's. A month the page does not show answers 400 `{"error": "month"}`.
 */
class Summary extends Action implements HttpGetActionInterface
{
    /**
     * The access rule of the page's read endpoints
     */
    public const ADMIN_RESOURCE = UsageAccess::VIEW_RESOURCE;

    /**
     * @param Context $context
     * @param UsageMonths $months
     * @param SummaryAnswer $summary
     * @param UsageJson $json
     */
    public function __construct(
        Context $context,
        private readonly UsageMonths $months,
        private readonly SummaryAnswer $summary,
        private readonly UsageJson $json
    ) {
        parent::__construct($context);
    }

    /**
     * Answer the summary of the month the request names
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->json->answer('usageSummary', function (): array {
            return $this->summary->forMonth($this->months->requested($this->getRequest()->getParam('month')));
        });
    }
}
