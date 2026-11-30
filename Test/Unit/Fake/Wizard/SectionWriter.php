<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake\Wizard;

use Hryvinskyi\AdminSetupWizard\Api\Data\ScopeIdInterface;
use Hryvinskyi\AdminSetupWizard\Api\SectionWriterInterface;

/**
 * Records every section write, or throws the failure the test sets instead of writing
 */
class SectionWriter implements SectionWriterInterface
{
    /**
     * Every write asked for: the scope, the section and its groups
     *
     * @var list<array{scope: string, section: string, groups: array<string, mixed>}>
     */
    public array $writes = [];

    /**
     * @param \Exception|null $failure Thrown by every write, after it is recorded
     */
    public function __construct(
        private readonly ?\Exception $failure = null
    ) {
    }

    /**
     * @inheritDoc
     */
    public function write(ScopeIdInterface $scope, string $section, array $groups): void
    {
        $this->writes[] = ['scope' => $scope->toString(), 'section' => $section, 'groups' => $groups];
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
