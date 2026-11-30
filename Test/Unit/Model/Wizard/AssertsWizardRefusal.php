<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Exception\InvalidWizardRequestException;

/**
 * Asserts that a wizard request is refused whole, and for which reason
 */
trait AssertsWizardRefusal
{
    /**
     * @param string $reason
     * @param callable(): mixed $run
     * @return InvalidWizardRequestException
     */
    private static function assertWizardRefused(string $reason, callable $run): InvalidWizardRequestException
    {
        try {
            $run();
        } catch (InvalidWizardRequestException $exception) {
            self::assertSame($reason, $exception->getReason(), $exception->getMessage());

            return $exception;
        }
        self::fail(sprintf('Expected the request to be refused for "%s".', $reason));
    }
}
