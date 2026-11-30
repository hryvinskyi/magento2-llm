<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Data\Outcome;
use Hryvinskyi\Llm\Api\Data\PriceSource;
use Hryvinskyi\Llm\Model\Feature\Feature;
use Hryvinskyi\Llm\Model\Feature\FeaturePresentations;
use Hryvinskyi\Llm\Model\Feature\FeatureRegistry;
use Hryvinskyi\Llm\Model\Usage\CallLine;
use Hryvinskyi\Llm\Test\Unit\Fake\FeaturePresentationFactory;
use Hryvinskyi\Llm\Test\Unit\Fake\Logger;

/**
 * The features the Usage page's tests read, declared with their presentation the way a consumer module declares them,
 * and journal lines of them
 *
 * `usage_write` (writing) declares a module label, two places and a result note; `usage_decide` (decision) declares
 * nothing beyond what every feature must.
 */
trait BuildsUsageFeatures
{
    /**
     * The registry of the two features
     *
     * @return FeatureRegistry
     */
    private static function usageFeatures(): FeatureRegistry
    {
        return new FeatureRegistry([
            'usage_write' => new Feature(
                'usage_write',
                'Write a line',
                'writing',
                'Test_Module',
                'The line and its language leave the store.',
                50,
                'Test product',
                'edit',
                'Writes a line.',
                ['Screen one', 'Screen two'],
                'button',
                0,
                0,
                'Shown in the form; saved only when the form is saved'
            ),
            'usage_decide' => new Feature(
                'usage_decide',
                'Decide a thing',
                'decision',
                'Test_Module',
                'The thing leaves the store.'
            ),
        ]);
    }

    /**
     * Their presentations
     *
     * @return FeaturePresentations
     */
    private static function usagePresentations(): FeaturePresentations
    {
        return new FeaturePresentations(self::usageFeatures(), new FeaturePresentationFactory(), new Logger());
    }

    /**
     * A journal line of `usage_write` sent to `test_writer`, answered and priced from the catalogue unless told
     * otherwise
     *
     * @param array{id?: int, outcome?: Outcome, reason?: string, inputTokens?: int, outputTokens?: int,
     *     estimated?: bool, actor?: string, subject?: string, costNano?: int|null, source?: PriceSource|null,
     *     model?: string, feature?: string} $changes
     * @return CallLine
     */
    private static function usageLine(array $changes = []): CallLine
    {
        return new CallLine(
            $changes['id'] ?? 41,
            '2026-11-14 13:58:40',
            $changes['feature'] ?? 'usage_write',
            'test_writer',
            $changes['model'] ?? 'writer-model',
            $changes['outcome'] ?? Outcome::Answered,
            $changes['reason'] ?? '',
            $changes['inputTokens'] ?? 342,
            $changes['outputTokens'] ?? 58,
            1400,
            $changes['estimated'] ?? false,
            $changes['actor'] ?? 'admin',
            $changes['subject'] ?? 'chatw_visitor',
            array_key_exists('costNano', $changes) ? $changes['costNano'] : 632_000,
            array_key_exists('source', $changes) ? $changes['source'] : PriceSource::Catalogue,
            7
        );
    }
}
