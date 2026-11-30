<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Controller\Adminhtml\Usage;

use Hryvinskyi\AdminUi\Api\Page\IslandPageInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageAccess;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageIslandFactoryInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageLinks;
use Hryvinskyi\Llm\Model\Usage\Answer\UsagePhrases;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * Shows the AI Models Usage page: the admin page host opened with the page's island before the page is rendered, so
 * an island that cannot be printed fails the request with the admin's error page instead of rendering an empty page
 */
class Index extends Action implements HttpGetActionInterface
{
    /**
     * The access rule of the page
     */
    public const ADMIN_RESOURCE = UsageAccess::VIEW_RESOURCE;

    /**
     * @param Context $context
     * @param IslandPageInterface $islandPage The page host the page's layout prints the island from
     * @param UsageIslandFactoryInterface $islands
     * @param UsagePhrases $phrases
     * @param PageFactory $pageFactory
     */
    public function __construct(
        Context $context,
        private readonly IslandPageInterface $islandPage,
        private readonly UsageIslandFactoryInterface $islands,
        private readonly UsagePhrases $phrases,
        private readonly PageFactory $pageFactory
    ) {
        parent::__construct($context);
    }

    /**
     * Open the page with its island and render it under its menu item and title
     *
     * @return Page
     * @throws \Hryvinskyi\AdminUi\Api\Exception\InvalidIslandException When the island cannot be printed
     * @throws \Magento\Framework\Exception\LocalizedException When a module's file cannot be resolved
     */
    public function execute(): Page
    {
        $this->islandPage->open($this->islands->create());

        $page = $this->pageFactory->create();
        if (!$page instanceof Page) {
            throw new \LogicException('The admin area renders admin pages.');
        }
        $page->setActiveMenu(UsageLinks::MENU_ID);
        $page->getConfig()->getTitle()->prepend($this->phrases->pageTitle());

        return $page;
    }
}
