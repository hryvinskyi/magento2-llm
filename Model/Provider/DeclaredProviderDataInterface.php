<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

/**
 * The parts of a provider's declaration the provider registry keeps, as declared, for the readers that own them:
 * `presentation`, `models` and `prices_as_of`.
 *
 * The registry checks the provider itself; each reader checks its own part when it is built, so a part declared
 * wrong fails the screens that read it and not the calls the provider serves.
 */
interface DeclaredProviderDataInterface
{
    /**
     * The codes of every declared provider, in declaration order
     *
     * @return list<string>
     */
    public function providerCodes(): array;

    /**
     * What a provider's item declares under one of the kept keys, as declared
     *
     * Null when it declares nothing there or no provider is declared under the code.
     *
     * @param string $providerCode
     * @param string $key
     * @return mixed
     */
    public function declaredValue(string $providerCode, string $key): mixed;
}
