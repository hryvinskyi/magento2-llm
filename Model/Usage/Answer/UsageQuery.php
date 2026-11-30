<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Api\FeatureRegistryInterface;
use Hryvinskyi\Llm\Model\Usage\CallFilter;
use Hryvinskyi\Llm\Model\Usage\UsageFiguresFactoryInterface;

/**
 * Reads what the Usage page's endpoints are asked, and refuses anything else
 *
 * No endpoint takes a free-form query: a filter is one of two words, a feature is the key of a registered feature, an
 * id is a whole number above 0, and a page size is clamped to 1–MAX_PAGE_SIZE. A refusal is a wizard request
 * refusal, so the endpoint answers 400 with its reason.
 *
 * @phpstan-type CallsQuery array{filter: CallFilter, before: int|null, size: int}
 * @phpstan-type FeatureSwitchRequest array{key: string, enabled: bool}
 */
class UsageQuery
{
    /**
     * The most lines a page of the log holds
     */
    public const MAX_PAGE_SIZE = 50;

    /**
     * The lines a page holds when the request names no size
     */
    public const DEFAULT_PAGE_SIZE = 20;

    /**
     * The filter of every line
     */
    public const FILTER_ALL = 'all';

    /**
     * The filter of the lines of calls that were not answered
     */
    public const FILTER_FAILED = 'failed';

    /**
     * The filter is not one of the two
     */
    public const REASON_FILTER = 'filter';

    /**
     * The feature is not the key of a registered feature
     */
    public const REASON_FEATURE = 'feature';

    /**
     * The line to page before is not a whole number above 0
     */
    public const REASON_BEFORE = 'before';

    /**
     * The page size is not a whole number
     */
    public const REASON_SIZE = 'size';

    /**
     * The line asked for is not a whole number above 0
     */
    public const REASON_ID = 'id';

    /**
     * The switch's body does not say `enabled` as true or false
     */
    public const REASON_ENABLED = 'enabled';

    /**
     * A whole number above 0 with no sign and no leading zero, short enough for an integer
     */
    private const ID_PATTERN = '/^[1-9][0-9]{0,17}$/D';

    /**
     * A whole number, maybe signed, short enough for an integer
     */
    private const SIZE_PATTERN = '/^-?[0-9]{1,9}$/D';

    /**
     * Each filter, and whether it holds only the lines of calls that were not answered
     */
    private const FILTERS = [
        self::FILTER_ALL => false,
        self::FILTER_FAILED => true,
    ];

    /**
     * @param FeatureRegistryInterface $features
     * @param UsageFiguresFactoryInterface $figures
     */
    public function __construct(
        private readonly FeatureRegistryInterface $features,
        private readonly UsageFiguresFactoryInterface $figures
    ) {
    }

    /**
     * What a page of the log is asked for: `filter`, `feature`, `before` and `size`, each optional
     *
     * @param array<mixed> $params The request's parameters
     * @return CallsQuery
     * @throws InvalidWizardRequestException
     */
    public function calls(array $params): array
    {
        $filter = $params['filter'] ?? self::FILTER_ALL;
        if (!is_string($filter) || !isset(self::FILTERS[$filter])) {
            $this->refuse(self::REASON_FILTER, 'A filter is "all" or "failed".');
        }

        return [
            'filter' => $this->figures->callFilter(self::FILTERS[$filter], $this->feature($params['feature'] ?? '')),
            'before' => $this->optionalId($params['before'] ?? null, self::REASON_BEFORE),
            'size' => $this->size($params['size'] ?? null),
        ];
    }

    /**
     * The line a request asks for, by its `id`
     *
     * @param array<mixed> $params The request's parameters
     * @return int
     * @throws InvalidWizardRequestException
     */
    public function callId(array $params): int
    {
        return $this->optionalId($params['id'] ?? null, self::REASON_ID)
            ?? $this->refuse(self::REASON_ID, 'A line is asked for by its id.');
    }

    /**
     * The feature a switch names and the state it asks for: `{"key": text, "enabled": bool}`
     *
     * @param array<mixed> $body The request's JSON body
     * @return FeatureSwitchRequest
     * @throws InvalidWizardRequestException
     */
    public function featureSwitch(array $body): array
    {
        $key = $this->feature($body['key'] ?? null);
        if ($key === '') {
            $this->refuse(self::REASON_FEATURE, 'A switch names the key of a registered feature.');
        }
        $enabled = $body['enabled'] ?? null;
        if (!is_bool($enabled)) {
            $this->refuse(self::REASON_ENABLED, 'A switch says "enabled" as true or false.');
        }

        return ['key' => $key, 'enabled' => $enabled];
    }

    /**
     * A registered feature's key, or empty for none
     *
     * @param mixed $value
     * @return string
     * @throws InvalidWizardRequestException
     */
    private function feature(mixed $value): string
    {
        if ($value === '') {
            return '';
        }
        if (!is_string($value) || !$this->features->has($value)) {
            $this->refuse(self::REASON_FEATURE, 'A feature is named by the key of a registered feature.');
        }

        return $value;
    }

    /**
     * A line's id, or null when none is given
     *
     * @param mixed $value
     * @param string $reason The reason a value that is no id is refused with
     * @return int|null
     * @throws InvalidWizardRequestException
     */
    private function optionalId(mixed $value, string $reason): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (!is_string($value) || preg_match(self::ID_PATTERN, $value) !== 1) {
            $this->refuse($reason, 'A line is named by a whole number above 0.');
        }

        return (int) $value;
    }

    /**
     * The page size asked for, held to 1–MAX_PAGE_SIZE; DEFAULT_PAGE_SIZE when none is given
     *
     * @param mixed $value
     * @return int
     * @throws InvalidWizardRequestException
     */
    private function size(mixed $value): int
    {
        if ($value === null || $value === '') {
            return self::DEFAULT_PAGE_SIZE;
        }
        if (is_string($value) && preg_match(self::SIZE_PATTERN, $value) === 1) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            $this->refuse(self::REASON_SIZE, 'A page size is a whole number.');
        }

        return max(1, min(self::MAX_PAGE_SIZE, $value));
    }

    /**
     * Refuse the request
     *
     * @param string $reason
     * @param string $message
     * @return never
     * @throws InvalidWizardRequestException Always
     */
    private function refuse(string $reason, string $message): never
    {
        throw new InvalidWizardRequestException($reason, $message);
    }
}
