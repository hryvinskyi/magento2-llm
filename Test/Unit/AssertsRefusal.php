<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Api\Exception\InvalidRequestException;

/**
 * Asserts that building something is refused, and for which machine-readable reason
 */
trait AssertsRefusal
{
    /**
     * @param string $reason
     * @param callable(): mixed $build
     * @return InvalidRequestException
     */
    private static function assertRequestRefused(string $reason, callable $build): InvalidRequestException
    {
        try {
            $build();
        } catch (InvalidRequestException $exception) {
            self::assertSame($reason, $exception->getReason(), $exception->getMessage());

            return $exception;
        }
        self::fail(sprintf('Expected an InvalidRequestException with reason "%s".', $reason));
    }

    /**
     * @param string $reason
     * @param callable(): mixed $build
     * @return InvalidDeclarationException
     */
    private static function assertDeclarationRefused(string $reason, callable $build): InvalidDeclarationException
    {
        try {
            $build();
        } catch (InvalidDeclarationException $exception) {
            self::assertSame($reason, $exception->getReason(), $exception->getMessage());

            return $exception;
        }
        self::fail(sprintf('Expected an InvalidDeclarationException with reason "%s".', $reason));
    }
}
