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
use Hryvinskyi\Llm\Api\ConnectionTesterInterface;
use Hryvinskyi\Llm\Model\Wizard\ConnectionItem;
use Hryvinskyi\Llm\Model\Wizard\ConnectionRequestReader;
use Hryvinskyi\Llm\Model\Wizard\TestAnswer;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;

/**
 * Tests a provider for the setup wizard's connection step, without saving anything
 *
 * The body is JSON, `{"provider": code, "endpoint"?: text, "credential"?: text}`: an endpoint and a key typed and not
 * saved, each left out for the stored one. The answer is the test's reason codes, the model ids and the three phrases
 * the screens print, `{successful, reason, refusal, origin, listed, models, word, note, line}`; it never carries the
 * key, nor anything the provider wrote. A refused request answers 400 `{"error": reason}`.
 */
class Test extends Action implements HttpPostActionInterface
{
    /**
     * The access rule of the wizard's connection
     */
    public const ADMIN_RESOURCE = ConnectionItem::ACL_RESOURCE;

    /**
     * @param Context $context
     * @param JsonBodyInterface $jsonBody
     * @param ConnectionRequestReader $requestReader
     * @param ConnectionTesterInterface $tester
     * @param TestAnswer $testAnswer
     * @param JsonAnswerInterface $jsonAnswer
     */
    public function __construct(
        Context $context,
        private readonly JsonBodyInterface $jsonBody,
        private readonly ConnectionRequestReader $requestReader,
        private readonly ConnectionTesterInterface $tester,
        private readonly TestAnswer $testAnswer,
        private readonly JsonAnswerInterface $jsonAnswer
    ) {
        parent::__construct($context);
    }

    /**
     * Test the provider the body names and answer what the test found
     *
     * @return Json
     */
    public function execute(): Json
    {
        return $this->jsonAnswer->answer('test', function (): array {
            $request = $this->requestReader->forTest($this->jsonBody->read($this->getRequest()));
            $result = $this->tester->test($request['provider'], $request['endpoint'], $request['credential']);

            return $this->testAnswer->of($result, $request['provider']);
        });
    }
}
