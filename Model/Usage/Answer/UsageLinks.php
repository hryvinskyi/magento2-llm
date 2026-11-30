<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\AdminSetupWizard\Api\Exception\UnknownWizardException;
use Hryvinskyi\AdminSetupWizard\Api\WizardAccessInterface;
use Hryvinskyi\AdminSetupWizard\Api\WizardDefinitionsInterface;
use Hryvinskyi\AdminSetupWizard\Api\WizardUrlsInterface;
use Magento\Backend\Model\UrlInterface;

/**
 * The addresses the Usage page calls and leads to, built for the signed-in session: admin addresses carry its secret
 * key, so the browser never builds one
 *
 * The endpoints are this module's. The setup wizard's address is read from the wizard's declaration through the wizard
 * package's own address rule; the page leads there for "Raise the budget", "Open Connect" and entering prices. The
 * wizard opens at its first step whatever address it is reached by — it takes no step to open at — so each of those
 * links is the wizard's own address. The wizard's links are left out for a user who may not open it.
 *
 * @phpstan-type Endpoints array{summary: string, calls: string, call: string, feature: string}
 * @phpstan-type WizardLinks array{setup: string, connect: string, models: string, limits: string}
 */
class UsageLinks
{
    /**
     * The menu item the page is under
     */
    public const MENU_ID = 'Hryvinskyi_Llm::usage';

    /**
     * The id of the AI models setup wizard
     */
    public const WIZARD_ID = 'ai_models';

    /**
     * The wizard's page action, appended to the wizard package's route
     */
    private const WIZARD_ACTION = 'index';

    /**
     * @param UrlInterface $urls
     * @param WizardDefinitionsInterface $wizards
     * @param WizardAccessInterface $wizardAccess
     */
    public function __construct(
        private readonly UrlInterface $urls,
        private readonly WizardDefinitionsInterface $wizards,
        private readonly WizardAccessInterface $wizardAccess
    ) {
    }

    /**
     * The addresses of the page's four endpoints
     *
     * @return Endpoints
     */
    public function endpoints(): array
    {
        return [
            'summary' => $this->urls->getUrl(UsageRoutes::SUMMARY),
            'calls' => $this->urls->getUrl(UsageRoutes::CALLS),
            'call' => $this->urls->getUrl(UsageRoutes::CALL),
            'feature' => $this->urls->getUrl(UsageRoutes::FEATURE),
        ];
    }

    /**
     * Where the page leads into the setup wizard; null when the wizard is not declared or the user may not open it
     *
     * @return WizardLinks|null
     * @throws InvalidDeclarationException When the wizard's declaration cannot be used
     * @throws UnknownWizardException Never: the wizard is looked up only once it is known to be declared
     */
    public function wizard(): ?array
    {
        if (!$this->wizards->has(self::WIZARD_ID) || !$this->wizardAccess->isAllowed(self::WIZARD_ID)) {
            return null;
        }
        $address = $this->urls->getUrl(
            WizardUrlsInterface::ROUTE . self::WIZARD_ACTION,
            [WizardUrlsInterface::WIZARD_PARAM => $this->wizards->get(self::WIZARD_ID)->getId()]
        );

        return ['setup' => $address, 'connect' => $address, 'models' => $address, 'limits' => $address];
    }
}
