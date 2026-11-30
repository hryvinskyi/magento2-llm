<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Model\Maker\Shape;

use Hryvinskyi\Llm\Api\Data\QuestionInterface;
use Hryvinskyi\Llm\Api\Data\QuestionKind;
use Hryvinskyi\Llm\Api\Exception\InvalidDeclarationException;

/**
 * The shape of each kind of question, declared in `etc/di.xml` under the kind's value.
 *
 * Every kind must have a shape and every shape must implement QuestionShapeInterface: a missing or wrong one
 * fails when the map is built, not when a question of that kind first arrives.
 */
class QuestionShapes
{
    /**
     * @var array<string, QuestionShapeInterface>
     */
    private readonly array $shapes;

    /**
     * @param array<mixed> $shapes question kind value => shape
     * @throws InvalidDeclarationException
     */
    public function __construct(array $shapes = [])
    {
        $valid = [];
        foreach (QuestionKind::cases() as $kind) {
            $shape = $shapes[$kind->value] ?? null;
            if (!$shape instanceof QuestionShapeInterface) {
                throw new InvalidDeclarationException(
                    InvalidDeclarationException::REASON_ADAPTER,
                    sprintf(
                        'Questions of kind "%s" have no shape that implements QuestionShapeInterface.',
                        $kind->value
                    )
                );
            }
            $valid[$kind->value] = $shape;
        }
        $this->shapes = $valid;
    }

    /**
     * The shape of a question's kind
     *
     * @param QuestionInterface $question
     * @return QuestionShapeInterface
     */
    public function of(QuestionInterface $question): QuestionShapeInterface
    {
        return $this->shapes[$question->getKind()->value];
    }
}
