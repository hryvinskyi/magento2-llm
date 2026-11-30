<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Provider;

use Hryvinskyi\Llm\Api\Data\ProviderPresentationInterface;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\ProviderPresentationsInterface;

/**
 * The presentation of every declared provider, read from the provider registry when this reader is built: a
 * presentation declared wrong fails here, naming its provider.
 */
class ProviderPresentations implements ProviderPresentationsInterface
{
    /**
     * @var array<string, ProviderPresentationInterface>
     */
    private readonly array $presentations;

    /**
     * @var ProviderPresentationInterface
     */
    private readonly ProviderPresentationInterface $fallback;

    /**
     * @param DeclaredProviderDataInterface $declarations
     * @param PresentationDeclaration $presentationDeclaration
     * @throws InvalidDeclarationException
     */
    public function __construct(
        DeclaredProviderDataInterface $declarations,
        PresentationDeclaration $presentationDeclaration
    ) {
        $presentations = [];
        foreach ($declarations->providerCodes() as $code) {
            $presentations[$code] = $presentationDeclaration->read(
                $code,
                $declarations->declaredValue($code, 'presentation')
            );
        }
        $this->presentations = $presentations;
        $this->fallback = $presentationDeclaration->read('', null);
    }

    /**
     * @inheritDoc
     */
    public function of(string $providerCode): ProviderPresentationInterface
    {
        return $this->presentations[$providerCode] ?? $this->fallback;
    }
}
