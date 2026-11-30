<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\AdminUi\Api\Page\IslandInterface;

/**
 * The Usage page's island, as the admin page host prints it: `ai-usage`, whose entry module is this module's usage
 * script, and whose page part is everything the island needs before it loads any data
 *
 * The page part holds the endpoints' addresses (with the session's secret key), whether the user may switch features
 * on and off, where the page leads into the setup wizard, and every fixed word of the page in the reader's language.
 * It holds no figure, no request and no state: the island asks the endpoints for those. The host prints it with `<`
 * and `>` escaped.
 *
 * One is created per request (UsageIslandFactoryInterface), so every part is read for the request's user and locale.
 *
 * @phpstan-import-type JsonObject from IslandInterface
 */
class UsageIsland implements IslandInterface
{
    /**
     * The island's name: the root's `data-role` and the prefix of its loading line's and document's
     */
    public const NAME = 'ai-usage';

    /**
     * The island's own class on the root, beside the kit's
     */
    public const ROOT_CLASS = 'ai-usage';

    /**
     * The island's entry module
     */
    public const ENTRY_FILE_ID = 'Hryvinskyi_Llm::js/usage/usage.js';

    /**
     * @param UsageLinks $links
     * @param UsageAccess $access
     * @param UsagePhrases $phrases
     */
    public function __construct(
        private readonly UsageLinks $links,
        private readonly UsageAccess $access,
        private readonly UsagePhrases $phrases
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @inheritDoc
     */
    public function getRootClass(): string
    {
        return self::ROOT_CLASS;
    }

    /**
     * @inheritDoc
     */
    public function getEntry(): string
    {
        return self::ENTRY_FILE_ID;
    }

    /**
     * @inheritDoc
     */
    public function getImports(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function getStyles(): array
    {
        return [];
    }

    /**
     * Get the page part of the island's document
     *
     * The endpoints, whether the user may switch features, the wizard's links (null when the user may not open the
     * wizard) and the page's phrases.
     *
     * @return JsonObject
     * @throws InvalidDeclarationException When the setup wizard's declaration cannot be used
     */
    public function getConfig(): array
    {
        return [
            'endpoints' => $this->links->endpoints(),
            'canSwitchFeatures' => $this->access->maySwitchFeatures(),
            'wizard' => $this->links->wizard(),
            'phrases' => $this->phrases->all(),
        ];
    }

    /**
     * @inheritDoc
     */
    public function getLoadingText(): string
    {
        return $this->phrases->loading();
    }

    /**
     * @inheritDoc
     */
    public function getFailedText(): string
    {
        return $this->phrases->failed();
    }
}
