<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Model\Usage\Answer;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\AttentionRuleInterface;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\AttentionRules;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\BudgetUsedUpRule;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\BudgetWarningRule;
use Hryvinskyi\Llm\Model\Usage\Answer\Attention\KeyRefusedRule;
use PHPUnit\Framework\TestCase;

/**
 * The attention strip shows one reason: a budget used up beats a refused key and the 80 % warning, a refused key beats
 * the warning, whatever order the rules are declared in; budget reasons need the current month, an active budget and,
 * for the warning, the admin's wish to be warned
 *
 * @phpstan-import-type Situation from AttentionRuleInterface
 */
class AttentionRulesTest extends TestCase
{
    public function testABudgetUsedUpBeatsBothOthersAndARefusedKeyBeatsTheWarning(): void
    {
        $rules = $this->rules();
        $everything = $this->situation(['shareUsed' => 1.2, 'keyRefused' => true]);
        $refusedAt90 = $this->situation(['shareUsed' => 0.9, 'keyRefused' => true]);

        self::assertSame('budget_used_up', $rules->kindFor($everything));
        self::assertSame('key_refused', $rules->kindFor($refusedAt90));
        self::assertSame('budget_80', $rules->kindFor($this->situation(['shareUsed' => 0.8])));
        self::assertSame('none', $rules->kindFor($this->situation(['shareUsed' => 0.79])));
    }

    public function testTheOrderIsThePrioritiesNotTheDeclaration(): void
    {
        $declaredBackwards = new AttentionRules([
            'warning' => new BudgetWarningRule(),
            'key' => new KeyRefusedRule(),
            'used_up' => new BudgetUsedUpRule(),
        ]);

        self::assertSame(
            'budget_used_up',
            $declaredBackwards->kindFor($this->situation(['shareUsed' => 1.0, 'keyRefused' => true]))
        );
        self::assertSame(
            'key_refused',
            $declaredBackwards->kindFor($this->situation(['shareUsed' => 0.95, 'keyRefused' => true]))
        );
    }

    public function testBudgetReasonsNeedTheCurrentMonthAnActiveBudgetAndForTheWarningTheWish(): void
    {
        $rules = $this->rules();

        self::assertSame('none', $rules->kindFor($this->situation(['shareUsed' => 1.5, 'currentMonth' => false])));
        self::assertSame('none', $rules->kindFor($this->situation(['shareUsed' => 1.5, 'budgetActive' => false])));
        self::assertSame('none', $rules->kindFor($this->situation(['shareUsed' => 0.9, 'warnsAt80' => false])));
        self::assertSame('none', $rules->kindFor($this->situation(['shareUsed' => null])));
        self::assertSame(
            'key_refused',
            $rules->kindFor($this->situation(['shareUsed' => 1.5, 'currentMonth' => false, 'keyRefused' => true])),
            'A refused key is about now, whatever month is shown.'
        );
    }

    public function testADeclaredRuleThatIsNoRuleIsRefused(): void
    {
        $this->expectException(InvalidDeclarationException::class);

        new AttentionRules(['odd' => new \stdClass()]);
    }

    /**
     * The three rules as they are wired
     *
     * @return AttentionRules
     */
    private function rules(): AttentionRules
    {
        return new AttentionRules([
            'budget_used_up' => new BudgetUsedUpRule(),
            'key_refused' => new KeyRefusedRule(),
            'budget_80' => new BudgetWarningRule(),
        ]);
    }

    /**
     * A situation on the current month with an active budget the admin wants to be warned about, and a working key
     *
     * @param array{currentMonth?: bool, budgetActive?: bool, shareUsed?: float|null, warnsAt80?: bool,
     *     keyRefused?: bool} $changes
     * @return Situation
     */
    private function situation(array $changes): array
    {
        return array_replace(
            [
                'currentMonth' => true,
                'budgetActive' => true,
                'shareUsed' => 0.1,
                'warnsAt80' => true,
                'keyRefused' => false,
            ],
            $changes
        );
    }
}
