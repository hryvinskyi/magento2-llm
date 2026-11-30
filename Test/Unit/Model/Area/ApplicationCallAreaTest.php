<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Area;

use Hryvinskyi\Llm\Api\Exception\ForbiddenAreaException;
use Hryvinskyi\Llm\Model\Area\ApplicationCallArea;
use Magento\Framework\App\State;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Where a call may be made, read from the application state
 */
class ApplicationCallAreaTest extends TestCase
{
    /**
     * @param string $area
     */
    #[DataProvider('forbiddenAreas')]
    public function testAStorefrontOrWebApiAreaIsRefused(string $area): void
    {
        try {
            (new ApplicationCallArea(self::stateIn($area)))->assertAllowed();
            self::fail(sprintf('A call in the "%s" area must be refused.', $area));
        } catch (ForbiddenAreaException $exception) {
            self::assertSame($area, $exception->getArea());
            self::assertStringContainsString($area, $exception->getMessage());
        }
    }

    /**
     * @param string $area
     */
    #[DataProvider('allowedAreas')]
    public function testTheAdminCronAndOtherAreasMayCall(string $area): void
    {
        (new ApplicationCallArea(self::stateIn($area)))->assertAllowed();

        $this->addToAssertionCount(1);
    }

    public function testAProcessThatSetNoAreaMayCall(): void
    {
        (new ApplicationCallArea(self::stateIn(null)))->assertAllowed();

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function forbiddenAreas(): array
    {
        return [
            'storefront' => ['frontend'],
            'REST' => ['webapi_rest'],
            'SOAP' => ['webapi_soap'],
            'GraphQL' => ['graphql'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function allowedAreas(): array
    {
        return [
            'admin' => ['adminhtml'],
            'cron' => ['crontab'],
            'global' => ['global'],
        ];
    }

    /**
     * An application state that reports the area given; null reports none set
     *
     * @param string|null $area
     * @return State
     */
    private static function stateIn(?string $area): State
    {
        $scope = new class implements ScopeInterface {
            public function getCurrentScope(): string
            {
                return 'global';
            }

            /**
             * @param string $scope
             * @return void
             */
            public function setCurrentScope($scope): void
            {
            }
        };

        return new class ($scope, $area) extends State {
            public function __construct(ScopeInterface $configScope, private readonly ?string $area)
            {
                parent::__construct($configScope);
            }

            public function getAreaCode(): string
            {
                if ($this->area === null) {
                    throw new LocalizedException(new Phrase('Area code is not set'));
                }

                return $this->area;
            }
        };
    }
}
