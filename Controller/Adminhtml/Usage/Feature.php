<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Controller\Adminhtml\Usage;

use Hryvinskyi\AdminSetupWizard\Api\Http\JsonBodyInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\FeatureSwitch;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageAccess;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageJson;
use Hryvinskyi\Llm\Model\Usage\Answer\UsageQuery;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Switches a feature on or off from the Usage page: a JSON body `{"key": text, "enabled": bool}`, the form key in the
 * query string as for every admin POST
 *
 * Takes the setup rule, not only the usage one. The answer is FeatureSwitch's: the feature's key, whether it is on,
 * and its state now. Safe to repeat. A refused request answers 400 with its reason.
 */
class Feature extends Action implements HttpPostActionInterface
{
    /**
     * The access rule of switching a feature
     */
    public const ADMIN_RESOURCE = UsageAccess::SWITCH_RESOURCE;

    /**
     * @param Context $context
     * @param JsonBodyInterface $jsonBody
     * @param UsageQuery $query
     * @param FeatureSwitch $switch
     * @param UsageJson $json
     */
    public function __construct(
        Context $context,
        private readonly JsonBodyInterface $jsonBody,
        private readonly UsageQuery $query,
        private readonly FeatureSwitch $switch,
        private readonly UsageJson $json
    ) {
        parent::__construct($context);
    }

    /**
     * Switch the feature the body names and answer its state
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->json->answer('usageFeature', function (): array {
            $request = $this->query->featureSwitch($this->jsonBody->read($this->getRequest()));

            return $this->switch->switch($request['key'], $request['enabled']);
        });
    }
}
