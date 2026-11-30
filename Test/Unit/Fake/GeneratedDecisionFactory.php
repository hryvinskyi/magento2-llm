<?php
/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

declare(strict_types=1);

namespace Hryvinskyi\Llm\Test\Unit\Fake;

use Hryvinskyi\Llm\Api\Protocol\DecisionProtocolInterface;
use Hryvinskyi\Llm\Api\Protocol\WritingProtocolInterface;
use Hryvinskyi\Llm\Model\Maker\DecisionPrompt;
use Hryvinskyi\Llm\Model\Maker\GeneratedDecision;
use Hryvinskyi\Llm\Model\Maker\ReasonGrammar;
use Hryvinskyi\Llm\Model\Maker\GeneratedDecisionFactoryInterface;
use Hryvinskyi\Llm\Model\Maker\Shape\ChoiceShape;
use Hryvinskyi\Llm\Model\Maker\Shape\Probability;
use Hryvinskyi\Llm\Model\Maker\Shape\QuestionShapes;
use Hryvinskyi\Llm\Model\Maker\Shape\YesNoShape;

/**
 * Builds the core's generated decision with real collaborators, without the object manager
 */
class GeneratedDecisionFactory implements GeneratedDecisionFactoryInterface
{
    /**
     * @var int
     */
    public int $built = 0;

    /**
     * @var CallLimits
     */
    public CallLimits $callLimits;

    /**
     * @param CallLimits|null $callLimits the limits every decision it builds reads; none for no limit
     */
    public function __construct(?CallLimits $callLimits = null)
    {
        $this->callLimits = $callLimits ?? new CallLimits();
    }

    public function over(WritingProtocolInterface $writing): DecisionProtocolInterface
    {
        $this->built++;

        return new GeneratedDecision(
            $writing,
            new DecisionPrompt(),
            self::shapes(),
            new WritingRequestFactory(),
            new DecisionResultFactory(),
            new UsageFactory(),
            new ReasonGrammar(),
            $this->callLimits
        );
    }

    /**
     * The shapes of both kinds of question
     *
     * @return QuestionShapes
     */
    public static function shapes(): QuestionShapes
    {
        return new QuestionShapes([
            'yes_no' => new YesNoShape(new AnswerFactory(), new Probability()),
            'choice' => new ChoiceShape(new AnswerFactory(), new Probability()),
        ]);
    }
}
