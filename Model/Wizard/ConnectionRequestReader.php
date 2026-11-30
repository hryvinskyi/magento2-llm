<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;
use Hryvinskyi\Llm\Api\Data\ProviderInterface;

/**
 * Reads what the wizard's connection endpoints are sent: the provider code, each optional field as text, and the
 * manual prices of a save.
 *
 * A field left out (or sent as null) is not given; a field of another type than text is refused with the field's
 * name as the reason. The prices are an object of model ids, each with its `in` and `out` price as text; any other
 * shape is refused as `prices`; a model id of digits alone reads as text, as JSON sent it. Whether a price is a price
 * is the saver's question. A typed key travels in the body alone and is handed on as given, never logged: the body
 * is a sensitive parameter of every method here.
 *
 * @phpstan-type TestRequest array{provider: string, endpoint: string, credential: string}
 * @phpstan-type SaveRequest array{
 *     provider: string,
 *     endpoint?: string,
 *     credential?: string,
 *     model?: string,
 *     strongModel?: string,
 *     prices?: array<string, array{in: string, out: string}>
 * }
 */
class ConnectionRequestReader
{
    /**
     * The provider is missing or not a provider code
     */
    public const REASON_PROVIDER = 'provider';

    /**
     * The prices are not an object of model ids, each with an `in` and an `out` price as text
     */
    public const REASON_PRICES = 'prices';

    /**
     * The optional fields, by their name in the body, each with the reason a value of another type than text is
     * refused with
     */
    private const FIELD_REASONS = [
        'endpoint' => 'endpoint',
        'credential' => 'credential',
        'model' => 'model',
        'strongModel' => 'strong_model',
    ];

    /**
     * What a test is asked: the provider, and the endpoint and key typed and not saved (empty for the stored ones)
     *
     * @param array<mixed> $body
     * @return TestRequest
     * @throws InvalidWizardRequestException
     */
    public function forTest(#[\SensitiveParameter] array $body): array
    {
        return [
            'provider' => $this->provider($body),
            'endpoint' => $this->optional($body, 'endpoint') ?? '',
            'credential' => $this->optional($body, 'credential') ?? '',
        ];
    }

    /**
     * What a save is asked: the provider, and each field that was given
     *
     * @param array<mixed> $body
     * @return SaveRequest
     * @throws InvalidWizardRequestException
     */
    public function forSave(#[\SensitiveParameter] array $body): array
    {
        $request = ['provider' => $this->provider($body)];
        foreach (array_keys(self::FIELD_REASONS) as $field) {
            $value = $this->optional($body, $field);
            if ($value !== null) {
                $request[$field] = $value;
            }
        }
        $prices = $this->prices($body['prices'] ?? null);
        if ($prices !== null) {
            $request['prices'] = $prices;
        }

        return $request;
    }

    /**
     * The manual prices sent, by model id; null when none were sent
     *
     * @param mixed $prices
     * @return array<string, array{in: string, out: string}>|null
     * @throws InvalidWizardRequestException
     */
    private function prices(mixed $prices): ?array
    {
        if ($prices === null) {
            return null;
        }
        if (!is_array($prices)) {
            $this->refusePrices();
        }
        $read = [];
        foreach ($prices as $model => $price) {
            $input = is_array($price) ? ($price['in'] ?? null) : null;
            $output = is_array($price) ? ($price['out'] ?? null) : null;
            if (!is_string($input) || !is_string($output)) {
                $this->refusePrices();
            }
            $read[(string) $model] = ['in' => $input, 'out' => $output];
        }

        return $read;
    }

    /**
     * Refuse prices of the wrong shape
     *
     * @return never
     * @throws InvalidWizardRequestException
     */
    private function refusePrices(): never
    {
        throw new InvalidWizardRequestException(
            self::REASON_PRICES,
            'The prices are not an object of model ids with an input and an output price each.'
        );
    }

    /**
     * The provider code the body names
     *
     * @param array<mixed> $body
     * @return string
     * @throws InvalidWizardRequestException
     */
    private function provider(#[\SensitiveParameter] array $body): string
    {
        $provider = $body['provider'] ?? null;
        if (!is_string($provider) || preg_match(ProviderInterface::CODE_PATTERN, $provider) !== 1) {
            throw new InvalidWizardRequestException(
                self::REASON_PROVIDER,
                'The request names no provider by its code.'
            );
        }

        return $provider;
    }

    /**
     * An optional text field; null when it is not given
     *
     * @param array<mixed> $body
     * @param string $field
     * @return string|null
     * @throws InvalidWizardRequestException
     */
    private function optional(#[\SensitiveParameter] array $body, string $field): ?string
    {
        $value = $body[$field] ?? null;
        if ($value === null || is_string($value)) {
            return $value;
        }

        throw new InvalidWizardRequestException(
            self::FIELD_REASONS[$field] ?? $field,
            sprintf('The field "%s" is not text.', $field)
        );
    }
}
