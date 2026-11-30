<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Usage\Answer\Attention;

use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * Chooses the one reason the Usage page's attention strip shows: the first rule that applies, in order of priority
 * (lowest first; rules of equal priority in the order they are declared), or none
 *
 * @phpstan-import-type Situation from AttentionRuleInterface
 */
class AttentionRules
{
    /**
     * The kind of a page that needs no strip
     */
    public const NONE = 'none';

    /**
     * The rules in the order they are asked
     *
     * @var list<AttentionRuleInterface>
     */
    private readonly array $ordered;

    /**
     * @param array<mixed> $rules name => rule
     * @throws InvalidDeclarationException When a declared rule is not an attention rule
     */
    public function __construct(array $rules = [])
    {
        $ordered = [];
        foreach ($rules as $name => $rule) {
            if (!$rule instanceof AttentionRuleInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf('The attention rule "%s" does not implement AttentionRuleInterface.', $name)
                );
            }
            $ordered[] = $rule;
        }
        usort(
            $ordered,
            static fn (AttentionRuleInterface $a, AttentionRuleInterface $b): int
                => $a->getPriority() <=> $b->getPriority()
        );
        $this->ordered = $ordered;
    }

    /**
     * The strip's kind for a situation
     *
     * @param Situation $situation
     * @return string
     */
    public function kindFor(array $situation): string
    {
        foreach ($this->ordered as $rule) {
            if ($rule->applies($situation)) {
                return $rule->getKind();
            }
        }

        return self::NONE;
    }
}
