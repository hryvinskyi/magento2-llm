<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

/**
 * The admin routes of the Usage page and its endpoints: the one place that names them
 *
 * Every address of the page is built from these — the page's own links, the setup wizard's link to the page and its
 * close route (`etc/di.xml` names PAGE as a constant). The admin menu item is the one place that cannot refer to a
 * constant, so it repeats PAGE.
 */
class UsageRoutes
{
    /**
     * The page
     */
    public const PAGE = 'hryvinskyi_llm/usage/index';

    /**
     * The summary of a month
     */
    public const SUMMARY = 'hryvinskyi_llm/usage/summary';

    /**
     * A page of the request log
     */
    public const CALLS = 'hryvinskyi_llm/usage/calls';

    /**
     * One request with its texts
     */
    public const CALL = 'hryvinskyi_llm/usage/call';

    /**
     * The feature switch
     */
    public const FEATURE = 'hryvinskyi_llm/usage/feature';
}
