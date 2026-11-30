<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Magento\Framework\Phrase;

/**
 * The fixed words of the Usage page, translated into the reader's language each time they are read
 *
 * The page's island prints every word from here or from the endpoints' answers; it assembles no sentence from English
 * literals of its own. `%1`, `%2` are filled by the island with a figure, a date or a name, in that order. No phrase
 * names a module the AI module does not depend on: what a feature does, where it is used and where it can be tried are
 * the feature's own declaration, carried by the answers.
 */
class UsagePhrases
{
    /**
     * Every phrase by key, in the reader's language
     *
     * @return array<string, string>
     */
    public function all(): array
    {
        $phrases = [
            'usage.module' => __('AI Models'),
            'usage.title' => __('Usage'),
            'usage.tab.usage' => __('Usage'),
            'usage.tab.setup' => __('Setup'),
            'usage.tabs' => __('AI Models'),
            'usage.loading' => __('Loading…'),
            'usage.not_available' => __('Not available'),
            'usage.retry' => __('Try again'),
            'usage.month' => __('Month'),
            'usage.badge.connected' => __('Connected'),
            'usage.badge.not_connected' => __('Not connected'),
            'usage.badge.off' => __('Switched off'),
            'usage.badge.budget_paused' => __('Paused: budget used up'),
            'usage.badge.key_refused' => __('Not available: key refused'),
            'usage.none.title' => __('AI Models is not connected'),
            'usage.none.text' => __(
                'Modules use it to write small pieces of text. Until a provider is connected their buttons say “Not '
                . 'available” and nothing is sent anywhere.'
            ),
            'usage.none.action' => __('Start setup'),
            'usage.off.text' => __(
                'AI Models is switched off: no feature sends anything until it is switched on in Setup.'
            ),
            'usage.attention.budget_used_up.pause' => __(
                'This month’s budget is used up. AI features are paused until %1; their buttons say so.'
            ),
            'usage.attention.budget_used_up.warn' => __(
                'This month’s budget is used up. Requests continue, as set in Setup.'
            ),
            'usage.attention.budget_used_up.action' => __('Raise the budget'),
            'usage.attention.key_refused' => __(
                'The provider has refused the API key since %1. AI features show “Not available” until a working key '
                . 'is saved.'
            ),
            'usage.attention.key_refused.action' => __('Open Connect'),
            'usage.attention.budget_80' => __('%1 of this month’s budget is used. At this pace it runs out on %2.'),
            'usage.attention.budget_80.no_date' => __('%1 of this month’s budget is used.'),
            'usage.attention.budget_80.action' => __('Change the budget'),
            'usage.connection.connected' => __('Connected'),
            'usage.connection.not_connected' => __('Not connected'),
            'usage.connection.key_refused' => __('Key refused'),
            'usage.connection.off' => __('Switched off'),
            'usage.connection.last_call' => __('%1 · last request %2.'),
            'usage.connection.no_call' => __('%1 · no request yet.'),
            'usage.connection.refused' => __('%1 refused the key at %2.'),
            'usage.connection.not_usable' => __('%1 · the connection is not complete. Finish it in Setup.'),
            'usage.budget.spent' => __('Spent in %1'),
            'usage.budget.tokens' => __('Tokens in %1'),
            'usage.budget.of' => __('of %1 budget'),
            'usage.budget.share_label' => __('%1 of the monthly budget used'),
            'usage.budget.resets' => __('Starts again on %1 (UTC).'),
            'usage.budget.pace' => __('At this pace about %1 by then.'),
            'usage.budget.none' => __('No monthly budget set'),
            'usage.budget.none.action' => __('Set a budget'),
            'usage.budget.unpriced' => __(
                'No monthly budget: the model’s price is not known. Enter its prices in Setup › Models.'
            ),
            'usage.budget.unpriced.action' => __('Enter prices'),
            'usage.budget.source.catalogue' => __('Estimated from the provider’s price list (as of %1).'),
            'usage.budget.source.manual' => __('Estimated from the prices you entered.'),
            'usage.facts.requests' => __('Requests'),
            'usage.facts.failed' => __('Failed'),
            'usage.facts.failed_value' => __('%1 · %2'),
            'usage.facts.tokens_in' => __('Tokens in'),
            'usage.facts.tokens_out' => __('Tokens out'),
            'usage.facts.unpriced' => __('Without a price'),
            'usage.features.title' => __('By feature'),
            'usage.features.subtitle' => __('This month. A feature that is off sends nothing.'),
            'usage.features.table' => __('Usage by feature'),
            'usage.features.feature' => __('Feature'),
            'usage.features.requests' => __('Requests'),
            'usage.features.tokens' => __('Tokens'),
            'usage.features.cost' => __('Cost'),
            'usage.features.state' => __('State'),
            'usage.features.switch_failed' => __('The feature could not be switched. Try again.'),
            'usage.switch.on' => __('On'),
            'usage.switch.off' => __('Off'),
            'usage.state.available' => __('On'),
            'usage.state.module_off' => __('Off'),
            'usage.state.feature_off' => __('Off'),
            'usage.state.not_configured' => __('Not available'),
            'usage.state.key_refused' => __('Not available'),
            'usage.state.budget_paused' => __('Paused until %1'),
            'usage.state.daily_limit_reached' => __('Daily limit reached'),
            'usage.log.title' => __('Requests'),
            'usage.log.subtitle' => __('The latest of %1 this month. Click one to see what was sent.'),
            'usage.log.subtitle_failed' => __('The latest %1 of %2 failed this month.'),
            'usage.log.subtitle_none' => __('Nothing yet'),
            'usage.log.table' => __('Recent requests'),
            'usage.log.chip.all' => __('All'),
            'usage.log.chip.failed' => __('Failed'),
            'usage.log.when' => __('When'),
            'usage.log.feature' => __('Feature'),
            'usage.log.tokens' => __('Tokens'),
            'usage.log.cost' => __('Cost'),
            'usage.log.result' => __('Result'),
            'usage.log.more' => __('Show more'),
            'usage.log.price_unknown' => __('Price not known'),
            'usage.log.not_reported' => __('Not reported'),
            'usage.log.error.title' => __('The log could not be loaded'),
            'usage.log.error.text' => __('Requests are still counted and the features keep working.'),
            'usage.log.empty.title' => __('No requests yet'),
            'usage.log.empty.text' => __(
                'A request appears here each time someone uses a feature backed by AI Models.'
            ),
            'usage.log.no_failed' => __('No failed request this month.'),
            'usage.days.title' => __('Cost per day'),
            'usage.days.label' => __('Cost per day from %1 to %2'),
            'usage.days.most' => __('Most on %1.'),
            'usage.days.nothing' => __('Nothing spent yet.'),
            'usage.days.day' => __('Day'),
            'usage.days.cost' => __('Cost'),
            'usage.days.requests' => __('Requests'),
            'usage.about.title' => __('About the numbers'),
            'usage.about.cost.catalogue' => __(
                'Cost is the token count times the provider’s price list. The provider’s invoice is what counts.'
            ),
            'usage.about.cost.manual' => __(
                'Cost is the token count times the prices you entered. The provider’s invoice is what counts.'
            ),
            'usage.about.cost.none' => __(
                'The model’s price is not known, so only tokens are counted. The provider’s invoice is what counts.'
            ),
            'usage.about.kept' => __(
                'The log keeps each request for %1 days, with what was sent and what came back for %2 days.'
            ),
            'usage.about.kept_no_texts' => __(
                'The log keeps each request for %1 days, without what was sent or what came back.'
            ),
            'usage.call.dialog' => __('Request'),
            'usage.call.close' => __('Close'),
            'usage.call.loading' => __('Loading…'),
            'usage.call.failed' => __('The request could not be loaded.'),
            'usage.call.not_found' => __('This request is no longer in the log.'),
            'usage.call.about' => __('About'),
            'usage.call.model' => __('Model'),
            'usage.call.tokens' => __('Tokens'),
            'usage.call.tokens_value' => __('%1 in, %2 out'),
            'usage.call.tokens_not_reported' => __('Tokens: not reported'),
            'usage.call.cost' => __('Cost'),
            'usage.call.took' => __('Took'),
            'usage.call.result' => __('Result'),
            'usage.call.asked' => __('Who asked'),
            'usage.call.sent' => __('Sent'),
            'usage.call.instructions' => __('Instructions'),
            'usage.call.came_back' => __('Came back'),
            'usage.call.nothing' => __('Nothing.'),
            'usage.call.purged' => __('What was sent and what came back are kept for %1 days; this request is older.'),
            'usage.call.not_kept' => __('What was sent and what came back are not kept.'),
            'usage.call.kept_for' => __('Kept for %1 days.'),
        ];

        return array_map(static fn (Phrase $phrase): string => (string) $phrase, $phrases);
    }

    /**
     * The page's title, in the reader's language
     *
     * @return string
     */
    public function pageTitle(): string
    {
        return (string) __('AI Models Usage');
    }

    /**
     * The line shown while the island loads, and to a browser that runs no script
     *
     * @return string
     */
    public function loading(): string
    {
        return (string) __('Loading the AI usage…');
    }

    /**
     * The line the island shows when it cannot start
     *
     * @return string
     */
    public function failed(): string
    {
        return (string) __('The Usage page could not be shown. Reload the page to try again.');
    }
}
